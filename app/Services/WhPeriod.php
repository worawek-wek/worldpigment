<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * งวดสต๊อกรายเดือน (22/12/2569) — ปิดทีละเดือนตามลำดับ · เดือนที่ปิดแล้วบันทึก/ยกเลิกเอกสารไม่ได้
 * ยอดยกไปไม่ต้องเก็บแยก: สมุดเคลื่อนไหวเพิ่มอย่างเดียว + เดือนที่ปิดถูกล็อก ⇒ คำนวณจาก tb_wh_movement ได้ค่าเดิมเสมอ
 */
class WhPeriod
{
    /** เรียกในทรานแซกชันก่อนเขียนเอกสารลงวันที่ $date — ล็อกแบบใช้ร่วม กันการปิดงวดแทรกระหว่างบันทึก */
    public static function assertOpen(string $date): void
    {
        static $ready = null;   // server ที่ยังไม่ได้รัน migration ปิดงวด = ไม่มีงวดที่ปิด
        if (!($ready ??= Schema::hasTable('tb_wh_period_lock'))) {
            return;
        }
        $to = DB::table('tb_wh_period_lock')->where('id', 1)->sharedLock()->value('closed_to');
        if ($to && $date <= $to) {
            throw new WhStockException('งวดเดือน ' . self::label(substr($date, 0, 7)) . ' ปิดแล้ว บันทึกหรือยกเลิกเอกสารของเดือนนี้ไม่ได้');
        }
    }

    public static function closedTo(): ?string
    {
        return DB::table('tb_wh_period_lock')->where('id', 1)->value('closed_to');
    }

    /** 2026-12 → 12/2569 */
    public static function label(string $period): string
    {
        return substr($period, 5, 2) . '/' . ((int) substr($period, 0, 4) + 543);
    }

    /** เดือนแรกที่ยังไม่ปิด (null = ยังไม่มีรายการสต๊อก) */
    public static function next(?string $closedTo): ?string
    {
        if ($closedTo) {
            return Carbon::parse($closedTo)->addDay()->format('Y-m');
        }
        $first = DB::table('tb_wh_movement')->min('move_date');

        return $first ? substr($first, 0, 7) : null;
    }

    private static function end(string $period): string
    {
        return Carbon::parse($period . '-01')->endOfMonth()->toDateString();
    }

    public static function close(string $period): void
    {
        DB::transaction(function () use ($period) {
            $to = DB::table('tb_wh_period_lock')->where('id', 1)->lockForUpdate()->value('closed_to');
            $end = self::end($period);
            if ($period !== self::next($to)) {
                throw new WhStockException('ต้องปิดงวดตามลำดับ — กรุณาโหลดหน้าใหม่');
            }
            if ($end >= now()->toDateString()) {
                throw new WhStockException('เดือน ' . self::label($period) . ' ยังไม่จบ ปิดได้ตั้งแต่วันที่ 1 ของเดือนถัดไป');
            }
            if ($n = DB::table('tb_wh_adjust')->where('status', 'pending')->where('adjust_date', '<=', $end)->count()) {
                throw new WhStockException("มีใบขอปรับปรุงยอดรออนุมัติ {$n} ใบในงวดนี้ ให้อนุมัติหรือไม่อนุมัติก่อน");
            }
            if ($n = DB::table('tb_wh_count')->where('status', 'counting')->where('count_date', '<=', $end)->count()) {
                throw new WhStockException("มีใบตรวจนับที่ยังไม่เสร็จ {$n} ใบในงวดนี้ ให้สรุปผลหรือยกเลิกก่อน");
            }
            DB::table('tb_wh_period_lock')->where('id', 1)->update(['closed_to' => $end]);
            self::log($period, 'close', null);
        }, 3);
    }

    /** เปิดงวดล่าสุดที่ปิดไว้คืน */
    public static function reopen(string $period, string $reason): void
    {
        DB::transaction(function () use ($period, $reason) {
            $to = DB::table('tb_wh_period_lock')->where('id', 1)->lockForUpdate()->value('closed_to');
            if (!$to || substr($to, 0, 7) !== $period) {
                throw new WhStockException('เปิดคืนได้เฉพาะงวดล่าสุดที่ปิดไว้ — กรุณาโหลดหน้าใหม่');
            }
            $prev = Carbon::parse($period . '-01')->subDay()->toDateString();
            $first = DB::table('tb_wh_movement')->min('move_date');
            DB::table('tb_wh_period_lock')->where('id', 1)->update(['closed_to' => $first && $prev >= substr($first, 0, 7) . '-01' ? $prev : null]);
            self::log($period, 'reopen', $reason);
        }, 3);
    }

    private static function log(string $period, string $action, ?string $reason): void
    {
        DB::table('tb_wh_period_log')->insert(['period' => $period, 'action' => $action, 'reason' => $reason, 'created_at' => now()] + WhStock::actor());
    }

    // รับ / จ่าย แยกตามทิศทางของประเภท ไม่ใช่เครื่องหมาย — การยกเลิกจึงหักออกจากฝั่งเดิม · การย้ายไม่นับ (รวมเป็น 0)
    private const IN = "IF(t.direction = 'IN', m.%s, 0)";
    private const OUT = "IF(t.direction = 'OUT', -m.%s, 0)";

    private static function moves(): Builder
    {
        return DB::table('tb_wh_movement as m')->join('tb_wh_movement_type as t', 't.code', '=', 'm.movement_code');
    }

    /** สรุปมูลค่าทุกเดือนตั้งแต่เดือนแรกถึงเดือนนี้ ใหม่ → เก่า */
    public static function months(): array
    {
        $sum = self::moves()->groupByRaw("DATE_FORMAT(m.move_date, '%Y-%m')")
            ->selectRaw("DATE_FORMAT(m.move_date, '%Y-%m') p, SUM(" . sprintf(self::IN, 'amount') . ') vin, SUM(' . sprintf(self::OUT, 'amount') . ') vout, SUM(m.amount) net, COUNT(DISTINCT m.doc_id) docs')
            ->get()->keyBy('p');
        if ($sum->isEmpty()) {
            return [];
        }
        $closedTo = self::closedTo();
        $next = self::next($closedTo);
        $logs = DB::table('tb_wh_period_log')->orderBy('id')->get()->groupBy('period');
        $out = [];
        $bal = 0.0;
        for ($p = $sum->keys()->min(); $p <= now()->format('Y-m'); $p = Carbon::parse($p . '-01')->addMonth()->format('Y-m')) {
            $s = $sum[$p] ?? null;
            $open = $bal;
            $bal = round($bal + (float) ($s->net ?? 0), 4);
            $out[] = (object) [
                'period' => $p, 'label' => self::label($p), 'open' => $open, 'in' => (float) ($s->vin ?? 0), 'out' => (float) ($s->vout ?? 0), 'close' => $bal, 'docs' => (int) ($s->docs ?? 0),
                'closed' => $closedTo && self::end($p) <= $closedTo, 'can_close' => $p === $next && self::end($p) < now()->toDateString(),
                'can_reopen' => $closedTo && substr($closedTo, 0, 7) === $p, 'logs' => $logs[$p] ?? collect(),
            ];
        }

        return array_reverse($out);
    }

    /** ยอดยกมา / รับ / จ่าย / คงเหลือ ต่อสินค้า ของเดือนนั้น */
    public static function detail(string $period): Collection
    {
        return self::range($period . '-01', self::end($period));
    }

    /** เหมือน detail() แต่เลือกช่วงวันที่ (Y-m-d ที่ตรวจแล้ว) คลัง และประเภทสินค้าได้ · move_* = ย้ายเข้า-ออกสุทธิ (มีค่าเมื่อเลือกคลัง) */
    public static function range(string $from, string $to, int $warehouseId = 0, ?string $itemType = null): Collection
    {
        $cols = [];
        $bind = [];
        foreach (['qty', 'amount'] as $c) {
            foreach (['open' => ['<', "m.$c"], 'in' => ['>=', sprintf(self::IN, $c)], 'out' => ['>=', sprintf(self::OUT, $c)], 'move' => ['>=', "IF(t.direction = 'MOVE', m.$c, 0)"]] as $k => [$op, $v]) {
                $cols[] = "SUM(IF(m.move_date $op ?, $v, 0)) {$k}_$c";
                $bind[] = $from;
            }
            $cols[] = "SUM(m.$c) close_$c";
        }

        return self::moves()->join('tb_wh_item as i', 'i.id', '=', 'm.item_id')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->when($warehouseId, fn ($q, $v) => $q->where('m.warehouse_id', $v))->when($itemType, fn ($q, $v) => $q->where('i.item_type', $v))
            ->where('m.move_date', '<=', $to)->groupBy('i.id', 'i.code', 'i.name', 'u.name')
            ->selectRaw('i.code, i.name, u.name unit, ' . implode(', ', $cols), $bind)
            ->havingRaw('open_qty <> 0 OR in_qty <> 0 OR out_qty <> 0 OR move_qty <> 0 OR close_qty <> 0 OR close_amount <> 0')->orderBy('i.code')->get();
    }
}
