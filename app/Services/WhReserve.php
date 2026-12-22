<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * การจองสินค้าให้ใบสั่งซื้อ (tb_wh_reservation) — 22/12/2569
 * จองลงถึงชั้นต้นทุน (Lot) แต่ไม่ผูกคลัง/จุดเก็บ → ย้ายของที่จองไว้ได้ตามปกติ
 * ของที่จองแล้วใบอื่นและการเบิกเข้าผลิตหยิบไม่ได้ จนกว่าจะปลดจอง (ตรวจที่ WhStock::issueFifo)
 */
class WhReserve
{
    /** ยอดจองที่ยังค้าง (ใช้ใน SQL ของ tb_wh_reservation) */
    public const OPEN_SQL = '(qty - qty_out - qty_released)';

    /** ยอดจองค้างต่อชั้นต้นทุน [lot_id => qty] · $orderno = เฉพาะใบสั่งซื้อนี้ */
    public static function openByLot(int $itemId, ?string $orderno = null): Collection
    {
        return DB::table('tb_wh_reservation')->where('item_id', $itemId)->when($orderno, fn ($q) => $q->where('orderno', $orderno))
            ->groupBy('lot_id')->selectRaw('lot_id, SUM(' . self::OPEN_SQL . ') q')->pluck('q', 'lot_id')->map(fn ($v) => round((float) $v, 3));
    }

    /**
     * สต๊อกที่หยิบได้ แยกตามคลัง + Lot + เกรด เรียงตามลำดับ FIFO
     * หักยอดที่จองไว้แล้ว ยกเว้นที่จองให้ $orderno เอง
     */
    public static function available(int $itemId, ?string $orderno = null): Collection
    {
        $rows = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')
            ->where('s.item_id', $itemId)->where('s.qty', '>', 0)->groupBy('s.lot_id', 's.warehouse_id', 'l.lot_no', 'l.grade', 'l.bag_weight', 'l.received_date')
            ->selectRaw('s.lot_id, s.warehouse_id, l.lot_no, l.grade, l.bag_weight, l.received_date, SUM(s.qty) qty')
            ->orderBy('l.received_date')->orderBy('s.lot_id')->get();
        $open = self::openByLot($itemId);
        $own = $orderno ? self::openByLot($itemId, $orderno) : collect();
        $total = $rows->groupBy('lot_id')->map(fn ($g) => (float) $g->sum('qty'));

        return $rows->each(function ($r) use ($open, $own, $total) {
            $free = $total[$r->lot_id] - ($open[$r->lot_id] ?? 0) + ($own[$r->lot_id] ?? 0);
            $r->qty = round(max(0, min((float) $r->qty, $free)), 3);
        })->filter(fn ($r) => $r->qty > 0)
            ->groupBy(fn ($r) => $r->warehouse_id . '|' . $r->lot_no . '|' . $r->grade)
            ->map(fn ($g) => (object) [
                'wh' => $g[0]->warehouse_id, 'lot' => $g[0]->lot_no, 'grade' => $g[0]->grade, 'qty' => round($g->sum('qty'), 3),
                'bag' => $g[0]->bag_weight === null ? null : (float) $g[0]->bag_weight,
            ])->values();
    }

    /**
     * จองให้ใบสั่งซื้อ — $lines: order_line, item_id, qty · lot = [lot_no, grade] ระบุ Lot (ไม่ส่ง = รับก่อนจองก่อน)
     * @return int จำนวนรายการจองที่สร้าง (0 = คำขอซ้ำ)
     */
    public static function reserve(string $orderno, array $lines, ?string $remark, ?string $key): int
    {
        return DB::transaction(function () use ($orderno, $lines, $remark, $key) {
            WhStock::lockItems(array_column($lines, 'item_id'));
            if ($key && DB::table('tb_wh_reservation')->where('request_key', $key)->exists()) {
                return 0;
            }
            $n = 0;
            foreach ($lines as $l) {
                $need = round((float) $l['qty'], 3);
                $open = self::openByLot($l['item_id']);
                $layers = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->where('s.item_id', $l['item_id'])
                    ->when(is_array($l['lot'] ?? null), fn ($q) => $q->where('l.lot_no', $l['lot'][0] ?? null)->where('l.grade', $l['lot'][1] ?? null))
                    ->groupBy('s.lot_id', 'l.received_date')->orderBy('l.received_date')->orderBy('s.lot_id')->selectRaw('s.lot_id, SUM(s.qty) qty')->get();
                foreach ($layers as $layer) {
                    $take = min($need, round((float) $layer->qty - ($open[$layer->lot_id] ?? 0), 3));
                    if ($take <= 0) {
                        continue;
                    }
                    DB::table('tb_wh_reservation')->insert([
                        'orderno' => $orderno, 'order_line' => $l['order_line'], 'item_id' => $l['item_id'], 'lot_id' => $layer->lot_id, 'qty' => $take,
                        'remark' => $remark, 'request_key' => $key, 'created_at' => now(), 'updated_at' => now(),
                    ] + WhStock::actor());
                    $need = round($need - $take, 3);
                    $n++;
                }
                if ($need > 0) {
                    $code = DB::table('tb_wh_item')->where('id', $l['item_id'])->value('code');
                    throw new WhStockException("{$code} ว่างให้จองไม่พอ — ขาดอีก " . WhStock::num($need));
                }
            }

            return $n;
        }, 3);
    }

    /** ปลดจองส่วนที่ยังไม่ได้จ่าย */
    public static function release(array $ids, string $reason): int
    {
        return DB::transaction(fn () => DB::table('tb_wh_reservation')->whereIn('id', $ids)->whereRaw(self::OPEN_SQL . ' > 0')->update([
            'qty_released' => DB::raw('qty - qty_out'), 'release_reason' => $reason, 'released_by_name' => WhStock::actor()['created_by_name'],
            'released_at' => now(), 'updated_at' => now(),
        ]), 3);
    }

    /** ใบจ่ายใช้ยอดที่จองไว้ (เรียกจาก WhStock ในทรานแซกชันเดียวกัน) */
    public static function consume(int $docId, string $orderno, int $lotId, float $qty): void
    {
        foreach (DB::table('tb_wh_reservation')->where('orderno', $orderno)->where('lot_id', $lotId)->whereRaw(self::OPEN_SQL . ' > 0')
            ->orderBy('id')->lockForUpdate()->selectRaw('id, ' . self::OPEN_SQL . ' open')->get() as $r) {
            $take = min($qty, (float) $r->open);
            if ($take <= 0) {
                break;
            }
            DB::table('tb_wh_reservation')->where('id', $r->id)->update(['qty_out' => DB::raw('qty_out + ' . sprintf('%.3F', $take)), 'updated_at' => now()]);
            DB::table('tb_wh_reservation_use')->insert(['doc_id' => $docId, 'reservation_id' => $r->id, 'qty' => $take]);
            $qty = round($qty - $take, 3);
        }
        if ($qty > 0) {   // ปลดจองพร้อมกันระหว่างที่จ่าย
            throw new WhStockException('การจองของใบสั่งซื้อนี้เปลี่ยนไประหว่างบันทึก กรุณาลองใหม่');
        }
    }

    /** ยกเลิกใบจ่าย = คืนยอดกลับเป็นจองเหมือนเดิม */
    public static function restore(int $docId): void
    {
        foreach (DB::table('tb_wh_reservation_use')->where('doc_id', $docId)->get() as $u) {
            DB::table('tb_wh_reservation')->where('id', $u->reservation_id)->update(['qty_out' => DB::raw('qty_out - ' . sprintf('%.3F', $u->qty)), 'updated_at' => now()]);
        }
        DB::table('tb_wh_reservation_use')->where('doc_id', $docId)->delete();
    }

    /** ยอดรวมของชั้นต้นทุนต้องไม่ต่ำกว่าที่จองไว้ (ใช้หลังตัดสต๊อกนอกเส้นทาง issueFifo) */
    public static function assertCovered(array $lotIds): void
    {
        $bad = DB::table('tb_wh_lot as l')->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')->whereIn('l.id', $lotIds)
            ->whereRaw('(SELECT IFNULL(SUM(s.qty), 0) FROM tb_wh_stock s WHERE s.lot_id = l.id) < (SELECT IFNULL(SUM(r.qty - r.qty_out - r.qty_released), 0) FROM tb_wh_reservation r WHERE r.lot_id = l.id)')
            ->first(['i.code', 'l.lot_no']);
        if ($bad) {
            throw new WhStockException('ทำรายการไม่ได้ — ' . $bad->code . ($bad->lot_no ? ' Lot ' . $bad->lot_no : '') . ' ถูกจองไว้ให้ใบสั่งซื้อ ให้ปลดจองก่อน');
        }
    }
}
