<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ใบตรวจนับ (22/12/2569) — 1 บรรทัด = สินค้า + Lot + เกรด + จุดเก็บ (รวมหลายชั้นต้นทุน เพราะหน้างานแยกไม่ออก)
 * สรุปผลแล้วผลต่างกลายเป็นใบขอปรับปรุงยอด รออนุมัติ
 */
class WhCount
{
    public const STATUSES = ['counting' => ['กำลังนับ', 'warning'], 'done' => ['สรุปผลแล้ว', 'success'], 'cancelled' => ['ยกเลิก', 'secondary']];

    private static function key(object $r): string
    {
        return json_encode([(int) $r->item_id, mb_strtoupper((string) $r->lot_no), mb_strtoupper((string) $r->grade), (int) $r->location_id]);
    }

    /** ชั้นต้นทุนที่มียอดในขอบเขตของใบ เรียงตาม FIFO */
    private static function layers(object $c): Collection
    {
        return DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->join('tb_wh_item as i', 'i.id', '=', 's.item_id')
            ->where('s.warehouse_id', $c->warehouse_id)->where('s.qty', '>', 0)
            ->when($c->location_id !== null, fn ($q) => $q->where('s.location_id', $c->location_id))
            ->when($c->item_type, fn ($q) => $q->where('i.item_type', $c->item_type))
            ->orderBy('i.code')->orderBy('l.received_date')->orderBy('l.id')
            ->get(['s.item_id', 's.lot_id', 's.location_id', 's.qty', 'l.lot_no', 'l.grade', 'l.bag_weight', 'l.unit_cost', 'l.received_date']);
    }

    /** $head: warehouse_id, location_id, item_type, remark, request_key — ยอดระบบ ณ ตอนนี้ จึงลงวันที่วันนี้เสมอ */
    public static function create(array $head): object
    {
        return DB::transaction(function () use ($head) {
            $date = now()->toDateString();
            DB::table('tb_wh_warehouse')->where('id', $head['warehouse_id'])->lockForUpdate()->value('id');   // กันสร้างใบซ้อนพร้อมกัน
            WhPeriod::assertOpen($date);
            $busy = DB::table('tb_wh_count as c')->leftJoin('tb_wh_adjust as a', 'a.id', '=', 'c.adjust_id')->where('c.warehouse_id', $head['warehouse_id'])
                ->where(fn ($q) => $q->where('c.status', 'counting')->orWhere('a.status', 'pending'))
                ->when($head['location_id'] !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('c.location_id')->orWhere('c.location_id', $head['location_id'])))
                ->when($head['item_type'], fn ($q, $v) => $q->where(fn ($w) => $w->whereNull('c.item_type')->orWhere('c.item_type', $v)))
                ->first(['c.count_no', 'c.status', 'a.adjust_no']);
            if ($busy) {
                throw new WhStockException($busy->status === 'counting' ? "มีใบตรวจนับ {$busy->count_no} ที่ยังไม่เสร็จในขอบเขตเดียวกัน"
                    : "ผลนับ {$busy->count_no} ยังรออนุมัติปรับยอด ({$busy->adjust_no}) — นับซ้ำตอนนี้จะปรับยอดซ้ำ");
            }

            $no = WhStock::nextNo('CT', $date);
            $id = DB::table('tb_wh_count')->insertGetId($head + ['count_no' => $no, 'count_date' => $date, 'status' => 'counting', 'created_at' => now(), 'updated_at' => now()] + WhStock::actor());
            $c = DB::table('tb_wh_count')->find($id);
            $rows = self::layers($c)->groupBy(fn ($r) => self::key($r))->map(fn ($g) => [
                'count_id' => $id, 'item_id' => $g[0]->item_id, 'lot_no' => $g[0]->lot_no, 'grade' => $g[0]->grade, 'location_id' => $g[0]->location_id,
                'bag_weight' => $g->pluck('bag_weight')->filter()->first(), 'system_qty' => round($g->sum('qty'), 3),
            ])->values();
            foreach ($rows->chunk(500) as $chunk) {
                DB::table('tb_wh_count_line')->insert($chunk->values()->all());
            }

            return $c;
        }, 3);
    }

    private static function lockCounting(int $id): object
    {
        $c = DB::table('tb_wh_count')->where('id', $id)->lockForUpdate()->first();
        if (!$c || $c->status !== 'counting') {
            throw new WhStockException('ใบตรวจนับนี้ไม่ได้อยู่ในสถานะกำลังนับแล้ว กรุณาโหลดหน้าใหม่');
        }

        return $c;
    }

    /** บันทึกยอดนับ [line_id => จำนวน หรือ null] */
    public static function save(int $id, array $qty): void
    {
        DB::transaction(function () use ($id, $qty) {
            self::lockCounting($id);
            foreach ($qty as $line => $v) {
                DB::table('tb_wh_count_line')->where('count_id', $id)->where('id', $line)->update(['counted_qty' => $v]);
            }
            DB::table('tb_wh_count')->where('id', $id)->update(['updated_at' => now()]);
        }, 3);
    }

    /** เพิ่มของที่พบแต่ไม่มีในใบ — $l: item_id, lot_no, grade, location_id, counted_qty */
    public static function addExtra(int $id, array $l): void
    {
        DB::transaction(function () use ($id, $l) {
            $c = self::lockCounting($id);
            if ($c->location_id !== null && (int) $c->location_id !== (int) $l['location_id']) {
                throw new WhStockException('ใบนี้นับเฉพาะจุดเก็บเดียว เพิ่มของจุดเก็บอื่นไม่ได้');
            }
            $item = DB::table('tb_wh_item')->where('id', $l['item_id'])->first(['item_type', 'bag_weight']);
            if ($c->item_type && $item->item_type !== $c->item_type) {
                throw new WhStockException('ประเภทของสินค้านี้ไม่อยู่ในขอบเขตของใบตรวจนับ');
            }
            if (DB::table('tb_wh_count_line')->where('count_id', $id)->get()->contains(fn ($r) => self::key($r) === self::key((object) $l))) {
                throw new WhStockException('มีรายการนี้ในใบแล้ว ให้แก้ยอดนับที่รายการเดิม');
            }
            DB::table('tb_wh_count_line')->insert($l + ['count_id' => $id, 'is_extra' => 'Y', 'bag_weight' => $item->bag_weight]);
        }, 3);
    }

    public static function removeExtra(int $id, int $line): void
    {
        DB::transaction(function () use ($id, $line) {
            self::lockCounting($id);
            DB::table('tb_wh_count_line')->where('count_id', $id)->where('id', $line)->where('is_extra', 'Y')->delete();
        }, 3);
    }

    public static function cancel(int $id): void
    {
        DB::transaction(function () use ($id) {
            self::lockCounting($id);
            DB::table('tb_wh_count')->where('id', $id)->update(['status' => 'cancelled', 'done_by_name' => WhStock::actor()['created_by_name'], 'done_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    /**
     * สรุปผล — $base: null = ถ้ายอดระบบเปลี่ยนระหว่างนับให้ถามก่อน · snapshot = เทียบยอดตอนสร้างใบ · current = เทียบยอดตอนนี้
     * @return array ['moved' => [ข้อความ]] = ต้องถามก่อน · ['adjust_no' => ?string] = เสร็จ (null = ไม่มีผลต่าง)
     */
    public static function finish(int $id, ?string $base): array
    {
        return DB::transaction(function () use ($id, $base) {
            $c = self::lockCounting($id);
            // อ่านแบบล็อกก่อนล็อกสินค้า — อ่านธรรมดาจะได้ภาพสต๊อกเก่า มองไม่เห็นรายการที่เพิ่งบันทึก
            $lines = DB::table('tb_wh_count_line')->where('count_id', $id)->orderBy('id')->lockForUpdate()->get();
            if ($n = $lines->whereNull('counted_qty')->count()) {
                throw new WhStockException("ยังไม่ได้ใส่ยอดนับ {$n} รายการ (ไม่พบของให้ใส่ 0)");
            }
            WhStock::lockItems($lines->pluck('item_id')->all());
            $codes = DB::table('tb_wh_item')->whereIn('id', $lines->pluck('item_id')->unique())->pluck('code', 'id');
            $lines->each(fn ($l) => $l->code = $codes[$l->item_id]);
            $layers = self::layers($c)->groupBy(fn ($r) => self::key($r));
            $now = fn ($l) => round((float) ($layers[self::key($l)] ?? collect())->sum('qty'), 3);

            $moved = $lines->filter(fn ($l) => $now($l) !== round((float) $l->system_qty, 3));
            if ($moved->isNotEmpty() && !$base) {
                return ['moved' => $moved->map(fn ($l) => $l->code . ($l->lot_no ? ' Lot ' . $l->lot_no : '') . ': ตอนสร้างใบ ' . WhStock::num($l->system_qty) . ' · ตอนนี้ ' . WhStock::num($now($l)))->values()->all()];
            }

            $adj = [];
            foreach ($lines as $l) {
                if ($base === 'current') {
                    DB::table('tb_wh_count_line')->where('id', $l->id)->update(['system_qty' => $now($l)]);
                    $l->system_qty = $now($l);
                }
                $diff = round((float) $l->counted_qty - (float) $l->system_qty, 3);
                $here = $layers[self::key($l)] ?? collect();
                $row = fn ($lot, $qty) => ['item_id' => $l->item_id, 'lot_id' => $lot?->lot_id, 'lot_no' => $l->lot_no, 'grade' => $l->grade, 'warehouse_id' => $c->warehouse_id,
                    'location_id' => $l->location_id, 'qty' => $qty, 'unit_cost' => $lot ? $lot->unit_cost : self::guessCost($l->item_id, $l->code), 'bag_weight' => $l->bag_weight];
                if ($diff > 0) {
                    $adj[] = $row($here->last() ?? self::knownLot($l), $diff);   // เกิน = เข้าชั้นล่าสุดของ Lot เดิม
                }
                foreach ($diff < 0 ? $here : [] as $lot) {                         // ขาด = ตัดชั้นเก่าก่อน
                    $take = min(-$diff, (float) $lot->qty);
                    if ($take > 0) {
                        $adj[] = $row($lot, -$take);
                        $diff = round($diff + $take, 3);
                    }
                }
                if ($diff < 0) {
                    throw new WhStockException($l->code . ($l->lot_no ? ' Lot ' . $l->lot_no : '') . ' ขาดมากกว่ายอดที่เหลือในระบบตอนนี้ — ให้เลือกเทียบกับยอดตอนนี้แทน');
                }
            }

            $req = $adj ? WhAdjust::request(['adjust_date' => $c->count_date, 'reason' => 'ตรวจนับ', 'remark' => 'จากใบตรวจนับ ' . $c->count_no, 'count_id' => $id, 'request_key' => null], $adj) : null;
            DB::table('tb_wh_count')->where('id', $id)->update(['status' => 'done', 'adjust_id' => $req?->id, 'done_by_name' => WhStock::actor()['created_by_name'], 'done_at' => now(), 'updated_at' => now()]);

            return ['adjust_no' => $req?->no];
        }, 3);
    }

    /** Lot เดียวกันที่เคยรับเข้า (หมดไปแล้วหรืออยู่ที่อื่น) — ใช้ชั้นเดิมเพื่อคงต้นทุนและลำดับ FIFO */
    private static function knownLot(object $l): ?object
    {
        return $l->lot_no === null ? null : DB::table('tb_wh_lot')->where('item_id', $l->item_id)->where('lot_no', $l->lot_no)
            ->when($l->grade === null, fn ($q) => $q->whereNull('grade'), fn ($q) => $q->where('grade', $l->grade))
            ->orderByDesc('received_date')->orderByDesc('id')->selectRaw('id lot_id, unit_cost')->first();
    }

    /** ต้นทุนของที่ไม่เคยรับเข้า: รับครั้งล่าสุดของสินค้านี้ → ราคาทุน → 0 */
    public static function guessCost(int $itemId, string $code): float
    {
        return (float) (DB::table('tb_wh_lot')->where('item_id', $itemId)->orderByDesc('received_date')->orderByDesc('id')->value('unit_cost') ?? WhItemSource::cost($code) ?? 0);
    }
}
