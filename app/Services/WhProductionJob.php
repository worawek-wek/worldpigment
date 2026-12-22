<?php

namespace App\Services;

use App\Models\WhItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * งานผลิต (tb_planning) ในมุมของคลัง — ค้นหา / สูตร / ยอดเบิก-คืนสะสม (22/12/2569) · อ่านอย่างเดียว
 * ใช้ร่วมโดยหน้าเบิกเข้าผลิตและคืนเข้าคลัง
 */
class WhProductionJob
{
    private static function query(): Builder
    {
        return DB::table('tb_planning as p')->leftJoin('tb_planning_header as h', 'h.id', '=', 'p.planning_header_id')
            ->select('p.id', 'p.red_bill_code', 'p.itemno', 'p.lot', 'p.weight', 'p.end_job', 'p.machine_no', 'h.orderno')
            ->selectRaw("COALESCE(NULLIF(p.company, ''), h.company) as dept");
    }

    public static function find(int $id): ?object
    {
        return self::query()->where('p.id', $id)->first();
    }

    /** เลขที่ใช้อ้างอิงบนเอกสาร = เลขที่ใบเบิก (Red Bill) ไม่มี = เลขที่ Order */
    public static function ref(object $job): ?string
    {
        return mb_substr((string) ($job->red_bill_code ?: $job->orderno), 0, 50) ?: null;
    }

    /** ผลค้นหาแบบ select2 · $issuedOnly = เฉพาะงานที่มีของเบิกค้างอยู่ (คืนได้) */
    public static function search(string $s, int $page, bool $issuedOnly): array
    {
        $like = '%' . addcslashes($s, '\\%_') . '%';
        $rows = self::query()
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.red_bill_code', 'like', $like)->orWhere('p.itemno', 'like', $like)
                ->orWhere('p.lot', 'like', $like)->orWhere('h.orderno', 'like', $like)))
            ->when($issuedOnly, fn ($q) => $q->whereIn('p.id', DB::table('tb_wh_doc as d')->join('tb_wh_movement as m', 'm.doc_id', '=', 'd.id')
                ->whereNotNull('d.planning_id')->groupBy('d.planning_id')->havingRaw('SUM(m.qty) < 0')->select('d.planning_id')))
            // งานที่ยังไม่จบขึ้นก่อน แล้วใหม่ → เก่า
            ->orderByRaw("CASE WHEN p.end_job = 'Y' THEN 1 ELSE 0 END")->orderByDesc('p.id')
            ->skip(($page - 1) * 30)->take(31)->get();

        return [
            'results' => $rows->take(30)->map(fn ($r) => ['id' => $r->id, 'text' => self::label($r)])->values(),
            'pagination' => ['more' => $rows->count() > 30],
        ];
    }

    public static function label(object $r): string
    {
        return implode(' · ', array_filter([$r->red_bill_code ?: ($r->orderno ?: 'ไม่มีเลขที่'), $r->itemno, $r->lot ? 'Lot ' . $r->lot : null, $r->end_job === 'Y' ? 'จบงานแล้ว' : null]));
    }

    /**
     * ส่วนผสมจากสูตร compo คูณน้ำหนัก TP ของงาน (Compp = % รวม 100)
     * รหัสที่มีสูตรมากกว่า 1 ชุด (คนละ TestNo) = ไม่เดา คืนค่าว่างพร้อมเหตุผล
     * @return array{lines: array, note: ?string}
     */
    public static function formula(object $job): array
    {
        $rows = DB::table('compo')->where('PdCode', trim((string) $job->itemno))->get(['PdCodes', 'Compp', 'TestNo']);
        if (trim((string) $job->itemno) === '' || $rows->isEmpty()) {
            return ['lines' => [], 'note' => 'ไม่มีสูตรของสินค้านี้ในระบบ กรุณาเลือกวัตถุดิบเอง'];
        }
        if ($rows->pluck('TestNo')->map(fn ($t) => (string) $t)->unique()->count() > 1) {
            return ['lines' => [], 'note' => 'สินค้านี้มีสูตรมากกว่า 1 ชุด กรุณาเลือกวัตถุดิบเอง'];
        }
        if (!((float) $job->weight > 0)) {
            return ['lines' => [], 'note' => 'งานนี้ยังไม่มีน้ำหนัก TP จึงคำนวณจำนวนจากสูตรไม่ได้'];
        }

        $codes = $rows->map(fn ($r) => trim((string) $r->PdCodes));
        $items = WhItem::whereIn('code', $codes)->where('is_active', 'Y')->get()->keyBy(fn ($i) => '#' . mb_strtoupper($i->code));
        $stock = DB::table('tb_wh_stock')->whereIn('item_id', $items->pluck('id'))->groupBy('item_id')->selectRaw('item_id, SUM(qty) qty')->pluck('qty', 'item_id');

        return ['note' => null, 'lines' => $rows->map(function ($r) use ($items, $stock, $job) {
            $code = trim((string) $r->PdCodes);
            $item = $items['#' . mb_strtoupper($code)] ?? null;

            return [
                'code' => $code, 'item_id' => $item?->id, 'text' => $item ? $item->code . ($item->name !== $item->code ? ' - ' . $item->name : '') : $code,
                'percent' => (float) $r->Compp, 'qty' => round((float) $job->weight * (float) $r->Compp / 100, 3), 'stock' => $item ? (float) ($stock[$item->id] ?? 0) : 0,
            ];
        })->filter(fn ($l) => $l['qty'] > 0)->values()->all()];
    }

    /**
     * ยอดเบิก / คืน / ใช้จริง ของงาน แยกตามชั้นต้นทุน (รายการที่ถูกยกเลิกหักกันเองในสมุดเคลื่อนไหว)
     * remain = เบิกแล้วยังไม่คืน = คืนได้สูงสุด
     */
    public static function lots(int $planningId): Collection
    {
        return DB::table('tb_wh_movement as m')->join('tb_wh_doc as d', 'd.id', '=', 'm.doc_id')
            ->join('tb_wh_lot as l', 'l.id', '=', 'm.lot_id')->join('tb_wh_item as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->where('d.planning_id', $planningId)
            ->groupBy('m.lot_id', 'm.item_id', 'i.code', 'i.name', 'u.name', 'u.decimals', 'l.lot_no', 'l.grade', 'l.bag_weight', 'l.unit_cost')
            ->selectRaw("m.lot_id, m.item_id, i.code, i.name, u.name as unit_name, u.decimals, l.lot_no, l.grade, l.bag_weight, l.unit_cost,
                SUM(IF(d.movement_code = 'RETURN_PROD', 0, -m.qty)) issued, SUM(IF(d.movement_code = 'RETURN_PROD', m.qty, 0)) returned, -SUM(m.qty) remain,
                MIN(m.move_date) first_date, MAX(m.id) last_id")
            ->orderBy('i.code')->orderBy('m.lot_id')->get();
    }
}
