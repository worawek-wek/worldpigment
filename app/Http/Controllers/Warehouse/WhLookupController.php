<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\WhItem;
use App\Models\WhLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ตัวช่วยค้นหาที่หน้าคลังหลายหน้าใช้ร่วมกัน (22/12/2569)
 * route name = whlookup.* โดยตั้งใจ — namespace ที่ไม่ผูกเมนู ใช้ได้ทุกหน้าโดยไม่ต้องติ๊กเมนูทะเบียนสินค้า
 * ⚠ ห้ามส่งราคาทุนจากที่นี่ (ไม่มีด่านสิทธิ์นอกจาก login)
 */
class WhLookupController extends Controller
{
    /** ค้นสินค้าในทะเบียน รูปแบบของ select2 · all=1 รวมที่ปิดใช้งาน (ดูประวัติ) */
    public function items(Request $request)
    {
        $s = trim((string) $request->q);
        $like = addcslashes($s, '\\%_');
        $size = 30;
        $page = max(1, (int) $request->page);

        $rows = WhItem::query()
            ->when(!$request->all, fn ($q) => $q->where('is_active', 'Y'))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', "%$like%")->orWhere('name', 'like', "%$like%"))
                ->orderByRaw('CASE WHEN code = ? THEN 0 WHEN code LIKE ? THEN 1 ELSE 2 END', [$s, "$like%"]))
            ->orderBy('code')->skip(($page - 1) * $size)->take($size + 1)->get(['id', 'code', 'name']);

        return response()->json([
            'results' => $rows->take($size)->map(fn ($r) => [
                'id' => $r->id, 'text' => $r->code . ($r->name !== $r->code ? ' - ' . $r->name : ''),
            ])->values(),
            'pagination' => ['more' => $rows->count() > $size],
        ]);
    }

    /** จุดเก็บที่เปิดใช้งาน แยกตามคลัง [warehouse_id => [[id, text]]] — ฝังในหน้าให้ JS เปลี่ยนตามคลังที่เลือก */
    public static function activeLocations(): array
    {
        $out = [];
        foreach (WhLocation::where('is_active', 'Y')->orderBy('sort')->orderBy('zone')->orderBy('code')->get(['id', 'warehouse_id', 'code', 'name']) as $l) {
            $out[$l->warehouse_id][] = [$l->id, $l->code . ($l->name ? ' - ' . $l->name : '')];
        }

        return $out;
    }

    /** สต๊อกแยกชั้นต้นทุน + จุดเก็บ ให้ฟอร์มย้าย / ปรับปรุง — ต้องเลือกคลังหรือสินค้าอย่างน้อย 1 อย่าง (เรียกจาก route ของหน้านั้น) */
    public static function stockRows(Request $request, int $max)
    {
        [$wh, $loc, $item] = [(int) $request->warehouse_id, (string) $request->location_id, (int) $request->item_id];
        if (!$wh && !$item) {
            return response()->json(['status' => 422, 'message' => 'กรุณาเลือกคลัง หรือสินค้า']);
        }
        $rows = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->join('tb_wh_item as i', 'i.id', '=', 's.item_id')
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 's.warehouse_id')
            ->leftJoin('tb_wh_location as c', 'c.id', '=', 's.location_id')->where('s.qty', '>', 0)
            ->when($wh, fn ($q) => $q->where('s.warehouse_id', $wh))->when($loc !== '', fn ($q) => $q->where('s.location_id', (int) $loc))
            ->when($item, fn ($q) => $q->where('s.item_id', $item))
            ->orderBy('i.code')->orderBy('l.received_date')->orderBy('l.id')->limit($max + 1)
            ->get(['s.id', 'i.code', 'i.name', 'l.lot_no', 'l.grade', 'l.bag_weight', 's.qty', 'u.name as unit', 'w.code as wh', 'c.code as loc']);

        return response()->json(['status' => 200, 'more' => $rows->count() > $max, 'rows' => $rows->take($max)->map(function ($r) {
            $r->qty = (float) $r->qty;
            $r->bag_weight = $r->bag_weight === null ? null : (float) $r->bag_weight;

            return $r;
        })]);
    }
}
