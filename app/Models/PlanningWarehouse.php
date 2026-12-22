<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlanningWarehouse extends Model
{
    use HasFactory;

    // ตารางลูก: การเข้าคลังของแต่ละ planning item (1 planning → หลายแถว) (29/10/2569)
    protected $table = 'tb_planning_warehouse';

    protected $guarded = [];

    /**
     * บันทึกแถวการเข้าคลังจากฟอร์มแก้ไข Planning Item แบบเทียบ id (02/11/2569) — เรียกภายในทรานแซกชันของผู้เรียก
     *  - แถวที่มี id = แก้ไขแถวนั้น · ไม่มี id = เพิ่มแถวใหม่ต่อท้าย · แถวว่างทั้งหมด = ข้าม
     *  - ลบเฉพาะแถวที่ฟอร์มเคยโหลดมา ($loaded_ids) แล้วหายไปจากฟอร์ม
     *  - แถวที่ฟอร์มไม่เคยเห็น (Worker เพิ่มระหว่างเปิดฟอร์มค้าง) ไม่ถูกแตะ
     */
    public static function mergeRows($planning_id, array $ids, array $loaded_ids, array $datetimes, array $weights, array $remarks, ?array $grades = null): void
    {
        // $grades = เกรด (warehouse_grade, 18/12/2569) คู่ขนาน · null = ไม่แตะคอลัมน์นี้ (ฟอร์มรุ่นเก่าที่เปิดค้าง)
        $grades = static::gradesIfSupported($grades);

        // แถวที่คลังรับเข้าสต๊อกแล้ว ห้ามแก้/ลบ (22/12/2569) — ต้องยกเลิกเอกสารรับเข้าก่อน
        // ล็อกแถวก่อนอ่านสถานะ กันคลังกดรับพร้อมกับที่ฟอร์มนี้กำลังบันทึก
        static::where('planning_id', $planning_id)->orderBy('id')->lockForUpdate()->get(['id']);
        $received = static::receivedIds($planning_id);

        $nextSort = ((int) static::where('planning_id', $planning_id)->max('sort')) + 1;

        $count = max(count($ids), count($datetimes), count($weights), count($remarks));
        $keep  = [];

        for ($i = 0; $i < $count; $i++) {
            $id       = (int) ($ids[$i] ?? 0);
            $datetime = trim((string) ($datetimes[$i] ?? ''));
            $remark   = trim((string) ($remarks[$i] ?? ''));
            if (in_array($id, $received, true)) {
                continue;
            }

            // ช่องน้ำหนักมาจาก js-number-format (มีคอมมาหลักพัน) → ตัดคอมมาแล้วแปลงเป็นตัวเลข
            $weight_raw = str_replace(',', '', trim((string) ($weights[$i] ?? '')));
            $weight_val = ($weight_raw !== '' && is_numeric($weight_raw)) ? (float) $weight_raw : null;

            $grade = $grades !== null ? static::grade($grades[$i] ?? null) : null;

            // ข้ามแถวที่ว่างทั้งหมด (แถวเดิมที่ถูกล้างค่า = ไม่อยู่ใน $keep จึงถูกลบด้านล่าง)
            if ($datetime === '' && $weight_val === null && $remark === '' && $grade === null) {
                continue;
            }

            $data = [
                'warehouse_datetime' => $datetime !== '' ? $datetime : null,
                'weight_warehouse' => $weight_val,
                'warehouse_remark' => $remark !== '' ? $remark : null,
            ];
            if ($grades !== null) {
                $data['warehouse_grade'] = $grade;
            }

            if ($id > 0) {
                static::where('planning_id', $planning_id)->where('id', $id)->update($data);
                $keep[] = $id;
            } else {
                static::create($data + ['planning_id' => $planning_id, 'sort' => $nextSort++]);
            }
        }

        static::where('planning_id', $planning_id)
            ->whereIn('id', array_diff($loaded_ids, $keep, $received))
            ->delete();
    }

    /**
     * id ของแถวที่คลังรับเข้าสต๊อกแล้ว (tb_wh_fg_receipt, 22/12/2569)
     * server ที่ยังไม่ได้สร้างตารางระบบคลัง = ไม่มีแถวไหนถูกล็อก
     */
    public static function receivedIds($planning_id): array
    {
        static $hasTable = null;
        $hasTable ??= \Illuminate\Support\Facades\Schema::hasTable('tb_wh_fg_receipt');
        if (!$hasTable || !$planning_id) {
            return [];
        }

        return static::where('planning_id', $planning_id)
            ->join('tb_wh_fg_receipt as k', 'k.planning_warehouse_id', '=', 'tb_planning_warehouse.id')
            ->where('k.status', 'received')->pluck('tb_planning_warehouse.id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * บันทึกการเข้าคลังแบบ "เพิ่มได้อย่างเดียว" (Worker portal, 29/10/2569 — ตรรกะเดียวกับ PlanningPacking::appendRows)
     *  - ทุกแถวที่ส่งมา = แถวใหม่ (insert, sort ต่อท้าย) · ข้ามแถวที่ว่างทั้งหมด
     *  - แถวเดิมไม่ถูกแก้ไข/ลบเลย
     */
    public static function appendRows($planning_id, array $datetimes, array $weights, array $remarks, ?array $grades = null): void
    {
        $grades = static::gradesIfSupported($grades);

        $nextSort = ((int) static::where('planning_id', $planning_id)->max('sort')) + 1;

        $count = max(count($datetimes), count($weights), count($remarks));

        for ($i = 0; $i < $count; $i++) {
            $datetime = trim((string) ($datetimes[$i] ?? ''));
            $remark   = trim((string) ($remarks[$i] ?? ''));

            $weight_raw = str_replace(',', '', trim((string) ($weights[$i] ?? '')));
            $weight_val = ($weight_raw !== '' && is_numeric($weight_raw)) ? (float) $weight_raw : null;

            $grade = $grades !== null ? static::grade($grades[$i] ?? null) : null;

            if ($datetime === '' && $weight_val === null && $remark === '' && $grade === null) {
                continue;
            }

            $data = [
                'planning_id'        => $planning_id,
                'warehouse_datetime' => $datetime !== '' ? $datetime : null,
                'weight_warehouse'   => $weight_val,
                'warehouse_remark'   => $remark !== '' ? $remark : null,
                'sort'               => $nextSort++,
            ];
            if ($grades !== null) {
                $data['warehouse_grade'] = $grade;
            }

            static::create($data);
        }
    }

    private static function grade($raw): ?string
    {
        $grade = mb_substr(trim((string) $raw), 0, 20);

        return $grade !== '' ? $grade : null;
    }

    /**
     * คืน $grades เฉพาะเมื่อตารางมีคอลัมน์ warehouse_grade แล้ว (18/12/2569)
     * กัน server ที่ยังไม่ได้รัน migration บันทึกการเข้าคลังไม่ได้ (Unknown column)
     */
    private static function gradesIfSupported(?array $grades): ?array
    {
        static $hasColumn = null;
        if ($grades === null) {
            return null;
        }
        if ($hasColumn === null) {
            $hasColumn = \Illuminate\Support\Facades\Schema::hasColumn((new static)->getTable(), 'warehouse_grade');
        }

        return $hasColumn ? $grades : null;
    }
}
