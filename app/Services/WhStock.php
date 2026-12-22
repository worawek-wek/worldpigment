<?php

namespace App\Services;

use App\Models\Emp;
use App\Models\WhDoc;
use Illuminate\Support\Facades\DB;

/**
 * แกนสต๊อกของระบบคลังสินค้า (22/12/2569)
 *
 * จุดเดียวที่เขียน tb_wh_lot / tb_wh_stock / tb_wh_movement — หน้าอื่นห้ามเขียนตรง
 *   receive()   รับเข้า: สร้างเอกสาร + ชั้นต้นทุนใหม่ต่อรายการ
 *   issue()     เบิกเข้าผลิต: สร้างเอกสารผูกกับงานผลิต แล้วตัดแบบ FIFO
 *   giveBack()  คืนจากการผลิต: กลับเข้าชั้นต้นทุนเดิม (ต้นทุนและลำดับ FIFO เดิม) ไม่เกินที่เบิกไป
 *   transfer()  ย้ายคลัง / จุดเก็บ
 *   adjust()    ปรับปรุงยอดตามใบที่อนุมัติแล้ว (เรียกจาก WhAdjust)
 *   issueFifo() ตัดออกจากชั้นที่รับก่อน (เรียกภายในทรานแซกชันของเอกสารจ่าย)
 *   void()      ยกเลิกเอกสาร: เพิ่มรายการกลับด้าน ไม่ลบของเดิม
 *
 * ยอดห้ามติดลบทุกกรณี · เดือนที่ปิดงวดแล้วบันทึก/ยกเลิกไม่ได้ (WhPeriod) · จำนวนเก็บ 3 ตำแหน่ง ปัดทุกครั้งที่คำนวณ
 */
class WhStock
{
    /**
     * รับเข้าคลัง — $head: doc_group, movement_code, doc_date (Y-m-d), ref_no, remark, request_key
     * $lines: item_id, lot_no, warehouse_id, location_id, qty, bag_weight, unit_cost, remark
     *   ไม่บังคับ: grade, ref_no, planning_warehouse_id (แถวเข้าคลังในแผนผลิต — รับซ้ำไม่ได้)
     */
    public static function receive(array $head, array $lines): WhDoc
    {
        return DB::transaction(function () use ($head, $lines) {
            $doc = self::createDoc($head);

            foreach (array_values($lines) as $i => $l) {
                $qty = round((float) $l['qty'], 3);
                $cost = round((float) $l['unit_cost'], 4);
                if ($qty <= 0) {
                    throw new WhStockException('จำนวนต้องมากกว่า 0');
                }

                $lineId = DB::table('tb_wh_doc_line')->insertGetId([
                    'doc_id' => $doc->id, 'line_no' => $i + 1, 'item_id' => $l['item_id'], 'lot_no' => $l['lot_no'], 'grade' => $l['grade'] ?? null, 'ref_no' => $l['ref_no'] ?? null,
                    'warehouse_id' => $l['warehouse_id'], 'location_id' => $l['location_id'],
                    'qty' => $qty, 'bag_weight' => $l['bag_weight'], 'unit_cost' => $cost,
                    'amount' => round($qty * $cost, 4), 'remark' => $l['remark'],
                ]);
                if (!empty($l['planning_warehouse_id']) && !DB::table('tb_wh_fg_receipt')->insertOrIgnore([
                    'planning_warehouse_id' => $l['planning_warehouse_id'], 'status' => 'received', 'doc_line_id' => $lineId,
                    'by_name' => $doc->created_by_name, 'created_at' => now(),
                ])) {
                    throw new WhStockException('บางรายการถูกรับเข้าไปแล้ว กรุณาโหลดตารางใหม่');
                }
                $lotId = DB::table('tb_wh_lot')->insertGetId([
                    'item_id' => $l['item_id'], 'lot_no' => $l['lot_no'], 'grade' => $l['grade'] ?? null, 'received_date' => $doc->doc_date,
                    'doc_line_id' => $lineId, 'qty_in' => $qty, 'unit_cost' => $cost,
                    'bag_weight' => $l['bag_weight'], 'created_at' => now(),
                ]);

                self::move($doc, $lineId, $lotId, $l['item_id'], $l['warehouse_id'], $l['location_id'], $qty, $cost);
            }

            return $doc;
        }, 3);
    }

    /**
     * ตัดออก — เบิกเข้าผลิต ($head มี planning_id) หรือจ่ายให้ลูกค้า ($head มี orderno — ใช้ของที่จองให้ใบนั้นก่อน)
     * $lines: item_id, warehouse_id, qty, remark · ไม่บังคับ: any_lot (false = เฉพาะ lot_no + grade ที่ส่งมา), order_line
     */
    public static function issue(array $head, array $lines): WhDoc
    {
        return DB::transaction(function () use ($head, $lines) {
            if (!empty($head['planning_id'])) {
                self::lockJob($head['planning_id']);
            }
            self::lockItems(array_column($lines, 'item_id'));
            $doc = self::createDoc($head);

            foreach (array_values($lines) as $i => $l) {
                $anyLot = $l['any_lot'] ?? true;
                $qty = round((float) $l['qty'], 3);
                $lineId = DB::table('tb_wh_doc_line')->insertGetId([
                    'doc_id' => $doc->id, 'line_no' => $i + 1, 'item_id' => $l['item_id'], 'warehouse_id' => $l['warehouse_id'], 'location_id' => 0,
                    'lot_no' => $anyLot ? null : $l['lot_no'], 'grade' => $anyLot ? null : $l['grade'], 'qty' => $qty, 'remark' => $l['remark'],
                ] + (isset($l['order_line']) ? ['order_line' => $l['order_line']] : []));
                $taken = self::issueFifo($doc, $lineId, $l['item_id'], $qty,
                    ['warehouse_id' => $l['warehouse_id']] + ($anyLot ? [] : ['lot_no' => $l['lot_no'], 'grade' => $l['grade']]));

                // ต้นทุนของรายการ = เฉลี่ยจากชั้นที่ตัดจริง
                $amount = round(array_sum(array_map(fn ($t) => $t['qty'] * $t['unit_cost'], $taken)), 4);
                DB::table('tb_wh_doc_line')->where('id', $lineId)->update(['amount' => $amount, 'unit_cost' => round($amount / $qty, 4)]);
            }

            return $doc;
        }, 3);
    }

    /** คืนจากการผลิต — $head ต้องมี planning_id · $lines: lot_id, qty, warehouse_id, location_id, remark */
    public static function giveBack(array $head, array $lines): WhDoc
    {
        return DB::transaction(function () use ($head, $lines) {
            self::lockJob($head['planning_id']);
            $out = WhProductionJob::lots($head['planning_id'])->keyBy('lot_id');
            $doc = self::createDoc($head);

            foreach (array_values($lines) as $i => $l) {
                $o = $out[$l['lot_id']] ?? null;
                $qty = round((float) $l['qty'], 3);
                if (!$o || $qty <= 0 || $qty > round((float) $o->remain, 3)) {
                    throw new WhStockException(($o ? $o->code . ($o->lot_no ? ' Lot ' . $o->lot_no : '') : 'รายการที่ ' . ($i + 1))
                        . ' คืนได้ไม่เกินที่เบิกไป (' . self::num($o->remain ?? 0) . ')');
                }
                if ($doc->doc_date < $o->first_date) {
                    throw new WhStockException('วันที่คืนต้องไม่ก่อนวันที่เบิก ' . $o->code . ' (' . date('d/m/Y', strtotime($o->first_date)) . ')');
                }
                $o->remain = (float) $o->remain - $qty;

                $cost = (float) $o->unit_cost;
                $lineId = DB::table('tb_wh_doc_line')->insertGetId([
                    'doc_id' => $doc->id, 'line_no' => $i + 1, 'item_id' => $o->item_id, 'lot_no' => $o->lot_no, 'grade' => $o->grade,
                    'warehouse_id' => $l['warehouse_id'], 'location_id' => $l['location_id'], 'qty' => $qty, 'bag_weight' => $o->bag_weight,
                    'unit_cost' => $cost, 'amount' => round($qty * $cost, 4), 'remark' => $l['remark'],
                ]);
                self::move($doc, $lineId, $o->lot_id, $o->item_id, $l['warehouse_id'], $l['location_id'], $qty, $cost);
            }

            return $doc;
        }, 3);
    }

    /** ย้ายคลัง / จุดเก็บ — $lines: stock_id (tb_wh_stock.id ต้นทาง), qty, to_warehouse_id, to_location_id · ชั้นต้นทุนเดิม มูลค่ารวมไม่เปลี่ยน */
    public static function transfer(array $head, array $lines): WhDoc
    {
        return DB::transaction(function () use ($head, $lines) {
            $from = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->whereIn('s.id', array_column($lines, 'stock_id'))
                ->get(['s.id', 's.lot_id', 's.item_id', 's.warehouse_id', 's.location_id', 'l.lot_no', 'l.grade', 'l.bag_weight', 'l.unit_cost', 'l.received_date'])->keyBy('id');
            self::lockItems($from->pluck('item_id')->all());
            $doc = self::createDoc($head);

            foreach (array_values($lines) as $i => $l) {
                $s = $from[$l['stock_id']] ?? null;
                $qty = round((float) $l['qty'], 3);
                if (!$s || $qty <= 0) {
                    throw new WhStockException('รายการที่ ' . ($i + 1) . ' ไม่ถูกต้อง');
                }
                if ($s->warehouse_id == $l['to_warehouse_id'] && $s->location_id == $l['to_location_id']) {
                    throw new WhStockException('รายการที่ ' . ($i + 1) . ' ปลายทางเป็นที่เดิม');
                }
                if ($doc->doc_date < $s->received_date) {
                    throw new WhStockException('วันที่ย้ายต้องไม่ก่อนวันที่รับเข้าของรายการที่ ' . ($i + 1) . ' (' . date('d/m/Y', strtotime($s->received_date)) . ')');
                }
                $cost = (float) $s->unit_cost;
                $lineId = DB::table('tb_wh_doc_line')->insertGetId([
                    'doc_id' => $doc->id, 'line_no' => $i + 1, 'item_id' => $s->item_id, 'lot_no' => $s->lot_no, 'grade' => $s->grade,
                    'warehouse_id' => $s->warehouse_id, 'location_id' => $s->location_id, 'to_warehouse_id' => $l['to_warehouse_id'], 'to_location_id' => $l['to_location_id'],
                    'qty' => $qty, 'bag_weight' => $s->bag_weight, 'unit_cost' => $cost, 'amount' => round($qty * $cost, 4), 'remark' => null,
                ]);
                self::move($doc, $lineId, $s->lot_id, $s->item_id, $s->warehouse_id, $s->location_id, -$qty, $cost);
                self::move($doc, $lineId, $s->lot_id, $s->item_id, $l['to_warehouse_id'], $l['to_location_id'], $qty, $cost);
            }

            return $doc;
        }, 3);
    }

    /** ใบเบิก/คืนของงานเดียวกันทำทีละใบ — กันคืนเกินที่เบิกเมื่อกดพร้อมกัน */
    private static function lockJob(int $planningId): void
    {
        if (!DB::table('tb_planning')->where('id', $planningId)->lockForUpdate()->value('id')) {
            throw new WhStockException('ไม่พบงานผลิตที่เลือก');
        }
    }

    /**
     * ตัดออกแบบ FIFO (วันที่รับ → ลำดับชั้น) — ต้องอยู่ในทรานแซกชันเดียวกับการสร้างเอกสาร
     * ใช้เฉพาะชั้นที่รับเข้าไม่เกินวันที่ของเอกสาร (ลงวันที่ย้อนหลังแล้วยอดใน Stock Card ต้องไม่ติดลบ)
     * $where: warehouse_id / location_id / lot_no / grade จำกัดขอบเขตที่ตัดได้ (ไม่ส่ง = ทุกที่)
     * @return array ชั้นที่ถูกตัด [lot_id, warehouse_id, location_id, qty, unit_cost]
     */
    public static function issueFifo(WhDoc $doc, ?int $lineId, int $itemId, float $qty, array $where = []): array
    {
        $need = $want = round($qty, 3);
        if ($need <= 0) {
            throw new WhStockException('จำนวนต้องมากกว่า 0');
        }
        self::lockItems([$itemId]);

        $q = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')
            ->where('s.item_id', $itemId)->where('s.qty', '>', 0)
            ->where('l.received_date', '<=', $doc->doc_date);
        foreach (['warehouse_id' => 's.warehouse_id', 'location_id' => 's.location_id', 'lot_no' => 'l.lot_no', 'grade' => 'l.grade'] as $k => $col) {
            if (array_key_exists($k, $where)) {
                $q->where($col, $where[$k]);
            }
        }
        $layers = $q->orderBy('l.received_date')->orderBy('l.id')->orderBy('s.id')->lockForUpdate()
            ->get(['s.lot_id', 's.warehouse_id', 's.location_id', 's.qty', 'l.unit_cost'])
            ->each(function ($l) {
                $l->qty = (float) $l->qty;
                $l->take = 0.0;
            });
        $have = round($layers->sum('qty'), 3);

        // ของแต่ละชั้นแบ่งเป็น: จองให้ใบสั่งซื้อของเอกสารนี้ (ใช้ก่อน) · ว่าง · จองให้ใบอื่น (ห้ามแตะ)
        $total = DB::table('tb_wh_stock')->where('item_id', $itemId)->groupBy('lot_id')->selectRaw('lot_id, SUM(qty) q')->pluck('q', 'lot_id');
        $open = WhReserve::openByLot($itemId);
        $own = $doc->orderno ? WhReserve::openByLot($itemId, $doc->orderno)->all() : [];
        $free = $total->map(fn ($t, $lot) => max(0, round((float) $t - ($open[$lot] ?? 0), 3)))->all();
        $fromOwn = [];
        foreach (['own', 'free'] as $pool) {
            foreach ($layers as $l) {
                $t = round(min($need, $l->qty - $l->take, ${$pool}[$l->lot_id] ?? 0), 3);
                if ($t <= 0) {
                    continue;
                }
                $l->take = round($l->take + $t, 3);
                ${$pool}[$l->lot_id] = round(${$pool}[$l->lot_id] - $t, 3);
                $need = round($need - $t, 3);
                if ($pool === 'own') {
                    $fromOwn[$l->lot_id] = round(($fromOwn[$l->lot_id] ?? 0) + $t, 3);
                }
            }
        }

        if ($need > 0) {
            $code = DB::table('tb_wh_item')->where('id', $itemId)->value('code');
            $can = round($want - $need, 3);
            throw new WhStockException("สต๊อก {$code} ไม่พอ — ณ วันที่ " . date('d/m/Y', strtotime($doc->doc_date)) . ' มี ' . self::num($have)
                . ($can < $have ? ' ใช้ได้ ' . self::num($can) . ' (ที่เหลือถูกจองไว้)' : '') . ' ต้องการ ' . self::num($want));
        }

        $taken = [];
        foreach ($layers as $l) {
            if ($l->take <= 0) {
                continue;
            }
            self::move($doc, $lineId, $l->lot_id, $itemId, $l->warehouse_id, $l->location_id, -$l->take, (float) $l->unit_cost);
            $taken[] = ['lot_id' => $l->lot_id, 'warehouse_id' => $l->warehouse_id, 'location_id' => $l->location_id, 'qty' => $l->take, 'unit_cost' => (float) $l->unit_cost];
        }
        foreach ($fromOwn as $lotId => $used) {
            WhReserve::consume($doc->id, $doc->orderno, $lotId, $used);
        }

        return $taken;
    }

    /** ล็อกสินค้าตามลำดับ id — เรียกก่อนเขียนรายการ ให้การตัดสต๊อก/จองของรหัสเดียวกันทำทีละใบ */
    public static function lockItems(array $ids): void
    {
        DB::table('tb_wh_item')->whereIn('id', array_unique($ids))->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** ยกเลิกเอกสาร — กลับด้านทุกรายการ ลงวันที่วันนี้ · ของถูกใช้ไปแล้ว (ยอดจะติดลบ) = ยกเลิกไม่ได้ */
    public static function void(int $docId, string $reason, ?string $docGroup = null): WhDoc
    {
        return DB::transaction(function () use ($docId, $reason, $docGroup) {
            $doc = WhDoc::where('id', $docId)->when($docGroup, fn ($q) => $q->where('doc_group', $docGroup))->lockForUpdate()->first();
            if (!$doc) {
                throw new WhStockException('ไม่พบเอกสาร');
            }
            if ($doc->status !== WhDoc::POSTED) {
                throw new WhStockException('เอกสารนี้ถูกยกเลิกไปแล้ว');
            }
            if ($doc->doc_group === 'AJ') {
                throw new WhStockException('เอกสารปรับปรุงยอดยกเลิกไม่ได้ ให้ขอปรับกลับด้วยใบใหม่');
            }
            WhPeriod::assertOpen($doc->doc_date);
            if ($doc->planning_id) {
                self::lockJob($doc->planning_id);
            }

            // อ่านแบบล็อก — ถ้าอ่านธรรมดาจะได้ภาพข้อมูลเก่า มองไม่เห็นการจองที่เพิ่งเกิดก่อนได้ล็อกสินค้า
            $moves = DB::table('tb_wh_movement')->where('doc_id', $doc->id)->where('is_void', 'N')->orderByDesc('id')->lockForUpdate()->get();
            self::lockItems($moves->pluck('item_id')->all());
            foreach ($moves as $m) {
                self::move($doc, $m->doc_line_id, $m->lot_id, $m->item_id, $m->warehouse_id, $m->location_id,
                    -(float) $m->qty, (float) $m->unit_cost, true);
            }

            WhReserve::restore($doc->id);
            WhReserve::assertCovered($moves->pluck('lot_id')->unique()->all());

            // ยกเลิกใบเบิกที่มีการคืนไปแล้ว = คืนเกินเบิก
            if ($doc->planning_id && ($bad = WhProductionJob::lots($doc->planning_id)->first(fn ($l) => round((float) $l->remain, 3) < 0))) {
                throw new WhStockException('ยกเลิกไม่ได้ — ' . $bad->code . ' จากใบนี้ถูกคืนเข้าคลังแล้ว ให้ยกเลิกใบคืนก่อน');
            }

            // คืนแถวเข้าคลังในแผนผลิตกลับไปรอรับ
            DB::table('tb_wh_fg_receipt')->whereIn('doc_line_id', DB::table('tb_wh_doc_line')->where('doc_id', $doc->id)->pluck('id'))->delete();

            $doc->update([
                'status' => WhDoc::VOID, 'void_at' => now(), 'void_reason' => $reason,
                'void_by_name' => self::actor()['created_by_name'],
            ]);

            return $doc;
        }, 3);
    }

    /** สร้างหัวเอกสาร + ออกเลข เช่น RO6912-0001 (ปี พ.ศ. 2 หลัก + เดือนของวันที่เอกสาร) */
    public static function createDoc(array $head): WhDoc
    {
        WhPeriod::assertOpen($head['doc_date']);

        return WhDoc::create($head + ['doc_no' => self::nextNo($head['doc_group'], $head['doc_date']), 'status' => WhDoc::POSTED] + self::actor());
    }

    /** เลขที่ถัดไป = คำนำหน้า + ปี พ.ศ. 2 หลัก + เดือนของวันที่เอกสาร เช่น RO6912-0001 (เรียกในทรานแซกชัน) */
    public static function nextNo(string $prefix, string $date): string
    {
        $d = \Carbon\Carbon::parse($date);
        $key = $prefix . substr((string) ($d->year + 543), -2) . $d->format('m');

        // คำสั่งเดียวได้ล็อกแบบเขียนทันที — INSERT IGNORE แล้วค่อย FOR UPDATE จะ deadlock เมื่อหลายคนกดพร้อมกัน
        DB::statement('INSERT INTO tb_wh_doc_run (run_key, last_no) VALUES (?, 1) ON DUPLICATE KEY UPDATE last_no = last_no + 1', [$key]);
        $no = DB::table('tb_wh_doc_run')->where('run_key', $key)->value('last_no');

        return $key . '-' . str_pad((string) $no, 4, '0', STR_PAD_LEFT);
    }

    /** ปรับปรุงยอดตามใบที่อนุมัติแล้ว (เรียกจาก WhAdjust ในทรานแซกชันเดียวกัน) — $lines = แถว tb_wh_adjust_line ทิศทางเดียวกันทั้งใบ */
    public static function adjust(array $head, array $lines): WhDoc
    {
        $doc = self::createDoc($head);
        foreach (array_values($lines) as $i => $l) {
            $qty = round((float) $l->qty, 3);
            $cost = (float) $l->unit_cost;
            $lineId = DB::table('tb_wh_doc_line')->insertGetId([
                'doc_id' => $doc->id, 'line_no' => $i + 1, 'item_id' => $l->item_id, 'lot_no' => $l->lot_no, 'grade' => $l->grade,
                'warehouse_id' => $l->warehouse_id, 'location_id' => $l->location_id, 'qty' => abs($qty), 'bag_weight' => $l->bag_weight,
                'unit_cost' => $cost, 'amount' => round(abs($qty) * $cost, 4), 'remark' => null,
            ]);
            $lotId = $l->lot_id;
            if (!$lotId) {
                if ($qty < 0) {
                    throw new WhStockException('ปรับลดต้องระบุ Lot ที่มีอยู่');
                }
                $lotId = DB::table('tb_wh_lot')->insertGetId([
                    'item_id' => $l->item_id, 'lot_no' => $l->lot_no, 'grade' => $l->grade, 'received_date' => $doc->doc_date, 'doc_line_id' => $lineId,
                    'qty_in' => $qty, 'unit_cost' => $cost, 'bag_weight' => $l->bag_weight, 'created_at' => now(),
                ]);
            }
            self::move($doc, $lineId, $lotId, $l->item_id, $l->warehouse_id, $l->location_id, $qty, $cost);
        }
        WhReserve::assertCovered(array_filter(array_map(fn ($l) => $l->lot_id, $lines)));

        return $doc;
    }

    /** เปลี่ยนยอด 1 จุด + จดสมุดเคลื่อนไหว ($qty บวก = เข้า, ลบ = ออก) */
    private static function move(WhDoc $doc, ?int $lineId, int $lotId, int $itemId, int $whId, int $locId, float $qty, float $cost, bool $void = false): void
    {
        $at = ['lot_id' => $lotId, 'warehouse_id' => $whId, 'location_id' => $locId];
        // สร้างแถวถ้ายังไม่มี พร้อมล็อกแบบเขียนทันที (กัน deadlock เหตุผลเดียวกับ createDoc)
        DB::statement('INSERT INTO tb_wh_stock (lot_id, warehouse_id, location_id, item_id, qty) VALUES (?, ?, ?, ?, 0) ON DUPLICATE KEY UPDATE qty = qty', [$lotId, $whId, $locId, $itemId]);
        $have = (float) DB::table('tb_wh_stock')->where($at)->lockForUpdate()->value('qty');

        $left = round($have + $qty, 3);
        if ($left < 0) {
            $i = DB::table('tb_wh_item')->where('id', $itemId)->value('code');
            $lot = DB::table('tb_wh_lot')->where('id', $lotId)->value('lot_no');
            throw new WhStockException(($void ? 'ยกเลิกไม่ได้ — ' : '') . "{$i}" . ($lot ? " Lot {$lot}" : '')
                . ' เหลือในจุดนี้ ' . number_format($have, 3) . ' แต่ต้องตัดออก ' . number_format(-$qty, 3)
                . ($void ? ' (ถูกเบิก ย้าย หรือจ่ายไปแล้ว)' : ''));
        }
        DB::table('tb_wh_stock')->where($at)->update(['qty' => $left]);

        DB::table('tb_wh_movement')->insert([
            'move_date' => $void ? now()->toDateString() : $doc->doc_date,
            'doc_id' => $doc->id, 'doc_line_id' => $lineId, 'movement_code' => $doc->movement_code, 'is_void' => $void ? 'Y' : 'N',
            'item_id' => $itemId, 'qty' => $qty, 'unit_cost' => $cost, 'amount' => round($qty * $cost, 4), 'created_at' => now(),
        ] + $at);
    }

    /** ผู้ทำรายการ (พนักงาน = empno / admin = users.id) พร้อมชื่อ ณ ตอนนั้น */
    public static function actor(): array
    {
        $a = AccessControl::currentAccount();
        $isEmp = $a instanceof Emp;
        $name = $isEmp ? (trim($a->empname . ' ' . $a->empsur) ?: $a->empno) : $a?->name;

        return [
            'created_by_type' => $a ? ($isEmp ? 'emp' : 'user') : null,
            'created_by'      => $a ? (string) ($isEmp ? $a->empno : $a->id) : null,
            'created_by_name' => $name === null ? null : mb_substr($name, 0, 150),
        ];
    }

    /** ถุง + เศษ จากจำนวนและน้ำหนักต่อถุง เช่น "40 ถุง + 5.5" · ไม่มีน้ำหนักต่อถุง = "" */
    public static function bagText($qty, $bagWeight): string
    {
        $w = (float) $bagWeight;
        if ($w <= 0) {
            return '';
        }
        $bags = floor(round((float) $qty / $w, 6));

        return self::bagLoose($bags, round((float) $qty - $bags * $w, 3));
    }

    public static function bagLoose($bags, $loose): string
    {
        $loose = (float) $loose;

        return number_format((float) $bags) . ' ถุง' . ($loose > 0 ? ' + ' . self::num($loose) : '');
    }

    /** ตัวเลขไม่เกิน 3 ตำแหน่ง ตัดศูนย์ท้าย */
    public static function num($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    }
}
