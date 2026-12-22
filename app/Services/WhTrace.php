<?php

namespace App\Services;

use App\Support\LegacyCharset;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ติดตาม Lot (22/12/2569) — ที่มา / ใช้ไปที่งานไหน / ส่งลูกค้าคนไหน · อ่านอย่างเดียว ไม่แสดงต้นทุน
 * วัตถุดิบ ↔ สินค้าสำเร็จรูป เชื่อมผ่านงานผลิต: ใบเบิก (tb_wh_doc.planning_id) และการรับจากแผนผลิต (tb_wh_fg_receipt)
 */
class WhTrace
{
    public static function search(string $q): Collection
    {
        $like = '%' . addcslashes($q, '\\%_') . '%';

        return DB::table('tb_wh_lot as l')->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->leftJoinSub(DB::table('tb_wh_stock')->groupBy('lot_id')->selectRaw('lot_id, SUM(qty) q'), 's', 's.lot_id', '=', 'l.id')
            ->whereNotNull('l.lot_no')->where(fn ($w) => $w->where('l.lot_no', 'like', $like)->orWhere('i.code', 'like', $like))
            ->groupBy('i.id', 'i.code', 'i.name', 'u.name', 'l.lot_no')
            ->selectRaw('i.id item_id, i.code, i.name, u.name unit, l.lot_no, MIN(l.received_date) received, SUM(IFNULL(s.q, 0)) qty')
            ->orderByRaw('CASE WHEN l.lot_no = ? THEN 0 ELSE 1 END', [$q])->orderByDesc('received')->orderBy('i.code')->limit(101)->get();
    }

    /** รายการของเอกสารที่ไม่ถูกยกเลิก */
    private static function moves(array $lotIds)
    {
        return DB::table('tb_wh_movement as m')->join('tb_wh_doc as d', 'd.id', '=', 'm.doc_id')->where('d.status', 'posted')->whereIn('m.lot_id', $lotIds);
    }

    public static function detail(int $itemId, string $lotNo): ?array
    {
        $item = DB::table('tb_wh_item as i')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')->where('i.id', $itemId)->first(['i.id', 'i.code', 'i.name', 'u.name as unit']);
        $ids = DB::table('tb_wh_lot')->where('item_id', $itemId)->where('lot_no', $lotNo)->pluck('id')->all();
        if (!$item || !$ids) {
            return null;
        }

        $in = self::moves($ids)->join('tb_wh_movement_type as t', 't.code', '=', 'd.movement_code')->where('t.direction', 'IN')->where('d.movement_code', '<>', 'RETURN_PROD')
            ->join('tb_wh_lot as l', 'l.id', '=', 'm.lot_id')->leftJoin('tb_wh_doc_line as n', 'n.id', '=', 'm.doc_line_id')
            ->leftJoin('tb_wh_fg_receipt as r', 'r.doc_line_id', '=', 'm.doc_line_id')->leftJoin('tb_planning_warehouse as pw', 'pw.id', '=', 'r.planning_warehouse_id')
            ->orderBy('d.doc_date')->orderBy('m.id')
            ->get(['d.doc_no', 'd.doc_date', 't.name as type', 'm.qty', 'l.grade', 'pw.planning_id', DB::raw('COALESCE(n.ref_no, d.ref_no) as ref_no'), 'd.remark']);
        $stock = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 's.warehouse_id')->leftJoin('tb_wh_location as c', 'c.id', '=', 's.location_id')
            ->whereIn('s.lot_id', $ids)->where('s.qty', '>', 0)->groupBy('w.code', 'c.code', 'l.grade')->selectRaw('w.code wh, c.code loc, l.grade, SUM(s.qty) qty')->orderBy('w.code')->get();
        $reserved = DB::table('tb_wh_reservation')->whereIn('lot_id', $ids)->whereRaw(WhReserve::OPEN_SQL . ' > 0')->groupBy('orderno')->selectRaw('orderno, SUM(' . WhReserve::OPEN_SQL . ') qty')->pluck('qty', 'orderno');

        // ใช้ผลิต: เบิกหักคืน ต่องาน + สินค้าที่ได้จากงานนั้น
        $used = self::moves($ids)->whereNotNull('d.planning_id')->groupBy('d.planning_id')->selectRaw('d.planning_id, -SUM(m.qty) qty, MIN(d.doc_date) first')
            ->orderBy('first')->get()->each(function ($u) {
                $u->job = WhProductionJob::find((int) $u->planning_id);
            });
        $outputs = self::outputs($used->pluck('planning_id')->all());
        $used->each(fn ($u) => $u->outputs = $outputs[$u->planning_id] ?? collect());

        $made = $in->pluck('planning_id')->filter()->unique()->values();   // Lot นี้ผลิตเองจากงานไหน

        return [
            'item' => $item, 'lotNo' => $lotNo, 'in' => $in, 'stock' => $stock, 'reserved' => $reserved, 'used' => $used,
            'shipped' => self::shipped($ids)->values(), 'lost' => -(float) self::moves($ids)->where('d.movement_code', 'ADJ_OUT')->sum('m.qty'),
            'made' => $made->map(fn ($p) => (object) ['job' => WhProductionJob::find((int) $p), 'materials' => WhProductionJob::lots((int) $p)->filter(fn ($l) => round((float) $l->remain, 3) > 0)]),
        ];
    }

    /** จ่ายให้ลูกค้า ต่อใบจ่าย + ชั้นต้นทุน */
    private static function shipped(array $lotIds): Collection
    {
        return self::moves($lotIds)->where('d.movement_code', 'DISPATCH')->leftJoin('morder as o', 'o.Orderno', '=', LegacyCharset::col('d.orderno'))
            ->groupBy('d.id', 'd.doc_no', 'd.doc_date', 'd.ref_no', 'd.orderno', 'o.Custno', 'o.Custname', 'm.lot_id')->orderBy('d.doc_date')->orderBy('d.id')
            ->selectRaw('m.lot_id, d.doc_no, d.doc_date, d.ref_no, d.orderno, o.Custno custno, o.Custname cust, -SUM(m.qty) qty')->get();
    }

    /** สินค้าที่รับเข้าคลังจากงานผลิต [planning_id => [สินค้า + Lot + ลูกค้าที่ได้รับ]] */
    private static function outputs(array $planningIds): Collection
    {
        $rows = DB::table('tb_planning_warehouse as pw')->join('tb_wh_fg_receipt as r', 'r.planning_warehouse_id', '=', 'pw.id')->join('tb_wh_lot as l', 'l.doc_line_id', '=', 'r.doc_line_id')
            ->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')->whereIn('pw.planning_id', $planningIds)->orderBy('l.id')
            ->get(['pw.planning_id', 'l.id as lot_id', 'l.lot_no', 'l.qty_in', 'i.id as item_id', 'i.code']);
        $ship = self::shipped($rows->pluck('lot_id')->all())->groupBy('lot_id');

        return $rows->groupBy('planning_id')->map(fn ($g) => $g->groupBy(fn ($r) => $r->item_id . '|' . $r->lot_no)->map(fn ($x) => (object) [
            'item_id' => $x[0]->item_id, 'code' => $x[0]->code, 'lot_no' => $x[0]->lot_no, 'qty' => $x->sum('qty_in'),
            'cust' => $x->flatMap(fn ($r) => $ship[$r->lot_id] ?? [])->map(fn ($s) => $s->cust ?: $s->orderno)->unique()->values(),
        ])->values());
    }
}
