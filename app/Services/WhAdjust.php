<?php

namespace App\Services;

use App\Models\WhDoc;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ใบขอปรับปรุงยอด (22/12/2569) — ยังไม่มีผลกับสต๊อกจนกว่าจะอนุมัติ · ผู้อนุมัติต้องไม่ใช่ผู้ขอ
 * อนุมัติแล้วแก้/ยกเลิกไม่ได้ (ปรับกลับด้วยใบใหม่)
 */
class WhAdjust
{
    public const REASONS = ['ตรวจนับ', 'สูญหาย', 'เสียหาย / เสื่อมสภาพ', 'บันทึกผิด', 'อื่น ๆ'];

    public const STATUSES = ['pending' => ['รออนุมัติ', 'warning'], 'approved' => ['อนุมัติแล้ว', 'success'], 'rejected' => ['ไม่อนุมัติ', 'danger']];

    /** $head: adjust_date, reason, remark, count_id, request_key · $lines: คอลัมน์ของ tb_wh_adjust_line (qty = ผลต่าง) */
    public static function request(array $head, array $lines): object
    {
        return DB::transaction(function () use ($head, $lines) {
            WhPeriod::assertOpen($head['adjust_date']);
            $no = WhStock::nextNo('AR', $head['adjust_date']);
            $id = DB::table('tb_wh_adjust')->insertGetId($head + ['adjust_no' => $no, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()] + WhStock::actor());
            foreach (array_values($lines) as $i => $l) {
                DB::table('tb_wh_adjust_line')->insert($l + ['adjust_id' => $id, 'line_no' => $i + 1]);
            }

            return (object) ['id' => $id, 'no' => $no];
        }, 3);
    }

    public static function isOwn(object $a): bool
    {
        $me = WhStock::actor();

        return $a->created_by !== null && $a->created_by_type === $me['created_by_type'] && $a->created_by === $me['created_by'];
    }

    public static function decide(int $id, bool $approve, ?string $remark): string
    {
        return DB::transaction(function () use ($id, $approve, $remark) {
            $a = DB::table('tb_wh_adjust')->where('id', $id)->lockForUpdate()->first();
            if (!$a || $a->status !== 'pending') {
                throw new WhStockException('ใบนี้ไม่ได้อยู่ในสถานะรออนุมัติแล้ว กรุณาโหลดหน้าใหม่');
            }
            if (self::isOwn($a)) {
                throw new WhStockException('อนุมัติใบที่ตัวเองขอไม่ได้ ต้องให้คนอื่นอนุมัติ');
            }
            if ($approve) {
                self::postLines($a);
            }
            DB::table('tb_wh_adjust')->where('id', $id)->update([
                'status' => $approve ? 'approved' : 'rejected', 'decided_by_name' => WhStock::actor()['created_by_name'],
                'decided_at' => now(), 'decide_remark' => $remark, 'updated_at' => now(),
            ]);

            return $a->adjust_no;
        }, 3);
    }

    private static function postLines(object $a): void
    {
        $lines = DB::table('tb_wh_adjust_line')->where('adjust_id', $a->id)->orderBy('line_no')->lockForUpdate()->get();
        WhStock::lockItems($lines->pluck('item_id')->all());
        // ลดก่อนเพิ่ม · 1 เอกสารต่อ 1 ทิศทาง
        foreach (['ADJ_OUT' => $lines->where('qty', '<', 0), 'ADJ_IN' => $lines->where('qty', '>', 0)] as $code => $part) {
            if ($part->isNotEmpty()) {
                WhStock::adjust(['doc_group' => 'AJ', 'movement_code' => $code, 'doc_date' => $a->adjust_date, 'ref_no' => $a->adjust_no,
                    'remark' => mb_substr($a->reason . ($a->remark ? ' — ' . $a->remark : ''), 0, 255)], $part->all());
            }
        }
    }

    /** สินค้า / คลัง / จุดเก็บ ถูกอ้างในใบปรับปรุงหรือใบตรวจนับ (ลบไม่ได้) — $col: item_id / warehouse_id / location_id */
    public static function refers(string $col, int $id): bool
    {
        return Schema::hasTable('tb_wh_adjust_line') && (DB::table('tb_wh_adjust_line')->where($col, $id)->exists()
            || DB::table($col === 'warehouse_id' ? 'tb_wh_count' : 'tb_wh_count_line')->where($col, $id)->exists());
    }

    /** เอกสารสต๊อกที่เกิดจากใบนี้ */
    public static function docs(string $adjustNo)
    {
        return WhDoc::where('doc_group', 'AJ')->where('ref_no', $adjustNo)->orderBy('id')->pluck('doc_no');
    }
}
