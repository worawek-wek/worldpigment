<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlanningPacking extends Model
{
    use HasFactory;

    // ตารางลูก: การบรรจุของแต่ละ planning item (1 planning → หลายแถว)
    // 16/12/2569: 1 แถว = 1 "ชุด" — วันเวลา · นน.บรรจุ · เกรด (pack_grade) · นน.เข้าคลัง (pack_weight_warehouse)
    //             · นน.ต่อหน่วย (pack_weight_unit) · หมายเหตุ
    protected $table = 'tb_planning_packing';

    protected $guarded = [];

    // ค่าสำรองเมื่ออ่าน config('planning.packing_grades') ไม่ได้ (18/12/2569 — host มี config cache ที่สร้างก่อนมี
    // config/planning.php ทำให้ dropdown เกรดว่าง) · แก้รายการจริงที่ config/planning.php แล้วเปิด /clc
    public const DEFAULT_GRADES = ['A', 'B', 'C'];

    /** ตัวเลือกเกรด (ชุดการบรรจุ + การเข้าคลัง) — ใช้ทุกฟอร์มและด่าน validate แทนการอ่าน config ตรง ๆ */
    public static function grades(): array
    {
        $grades = array_values(array_filter((array) config('planning.packing_grades', []), fn ($g) => trim((string) $g) !== ''));

        return $grades ?: self::DEFAULT_GRADES;
    }

    /**
     * บันทึกแถวการบรรจุจากฟอร์มแก้ไข Planning Item แบบเทียบ id (02/11/2569) — เรียกภายในทรานแซกชันของผู้เรียก
     *  - แถวที่มี id = แก้ไขแถวนั้น · ไม่มี id = เพิ่มแถวใหม่ต่อท้าย · แถวว่างทั้งหมด = ข้าม
     *  - ลบเฉพาะแถวที่ฟอร์มเคยโหลดมา ($loaded_ids) แล้วหายไปจากฟอร์ม
     *  - แถวที่ฟอร์มไม่เคยเห็น (Worker เพิ่มระหว่างเปิดฟอร์มค้าง) ไม่ถูกแตะ
     * $extra = ['grade' => [], 'weight_warehouse' => [], 'weight_unit' => []] คู่ขนาน (16/12/2569)
     *   ไม่ส่ง key มา = ไม่แตะคอลัมน์นั้นของแถวเดิม (กันฟอร์มรุ่นเก่าที่เปิดค้างล้างค่า)
     */
    public static function mergeRows($planning_id, array $ids, array $loaded_ids, array $datetimes, array $weights, array $remarks, array $extra = []): void
    {
        $nextSort = ((int) static::where('planning_id', $planning_id)->max('sort')) + 1;

        $count = max(count($ids), count($datetimes), count($weights), count($remarks));
        $keep  = [];

        for ($i = 0; $i < $count; $i++) {
            $id   = (int) ($ids[$i] ?? 0);
            $data = static::rowData($i, $datetimes, $weights, $remarks, $extra);

            // ข้ามแถวที่ว่างทั้งหมด (แถวเดิมที่ถูกล้างค่า = ไม่อยู่ใน $keep จึงถูกลบด้านล่าง)
            if ($data === null) {
                continue;
            }

            if ($id > 0) {
                static::where('planning_id', $planning_id)->where('id', $id)->update($data);
                $keep[] = $id;
            } else {
                static::create($data + ['planning_id' => $planning_id, 'sort' => $nextSort++]);
            }
        }

        static::where('planning_id', $planning_id)
            ->whereIn('id', array_diff($loaded_ids, $keep))
            ->delete();
    }

    /**
     * บันทึกการบรรจุแบบ "เพิ่มได้อย่างเดียว" (Worker portal, 22/10/2569)
     *  - ทุกแถวที่ส่งมา = แถวใหม่ (insert, sort ต่อท้าย) · ข้ามแถวที่ว่างทั้งหมด
     *  - แถวเดิมไม่ถูกแก้ไข/ลบเลย (ฝั่งจอแสดงอ่านอย่างเดียว และไม่ส่งมา)
     * คืนผลรวมน้ำหนักบรรจุทุกแถวของ planning หลังบันทึก (null = ไม่มีแถวไหนมีน้ำหนัก)
     */
    public static function appendRows($planning_id, array $datetimes, array $weights, array $remarks, array $extra = []): ?float
    {
        $nextSort = ((int) static::where('planning_id', $planning_id)->max('sort')) + 1;

        $count = max(count($datetimes), count($weights), count($remarks));

        for ($i = 0; $i < $count; $i++) {
            $data = static::rowData($i, $datetimes, $weights, $remarks, $extra);
            if ($data === null) {
                continue;
            }

            static::create($data + ['planning_id' => $planning_id, 'sort' => $nextSort++]);
        }

        return static::totalWeight($planning_id);
    }

    /**
     * แปลงค่าแถวที่ $i จาก array คู่ขนานเป็นข้อมูลสำหรับบันทึก — null = แถวว่างทั้งหมด (ข้าม)
     * ช่องน้ำหนักมาจาก js-number-format / js-comma (มีคอมมาหลักพัน) → ตัดคอมมาแล้วแปลงเป็นตัวเลข
     */
    private static function rowData(int $i, array $datetimes, array $weights, array $remarks, array $extra): ?array
    {
        $datetime = trim((string) ($datetimes[$i] ?? ''));
        $remark   = trim((string) ($remarks[$i] ?? ''));
        $weight   = static::number($weights[$i] ?? null);

        $data = [
            'packing_datetime' => $datetime !== '' ? $datetime : null,
            'weight_packing'   => $weight,
            'pack_remark'      => $remark !== '' ? $remark : null,
        ];

        // ช่องเพิ่ม 16/12/2569 — เขียนเฉพาะเมื่อผู้เรียกส่ง key นั้นมา
        if (array_key_exists('grade', $extra)) {
            $grade = mb_substr(trim((string) ($extra['grade'][$i] ?? '')), 0, 20);
            $data['pack_grade'] = $grade !== '' ? $grade : null;
        }
        if (array_key_exists('weight_warehouse', $extra)) {
            $data['pack_weight_warehouse'] = static::number($extra['weight_warehouse'][$i] ?? null);
        }
        if (array_key_exists('weight_unit', $extra)) {
            $data['pack_weight_unit'] = static::number($extra['weight_unit'][$i] ?? null);
        }

        $hasValue = collect($data)->contains(fn ($v) => $v !== null);

        return $hasValue ? $data : null;
    }

    /**
     * อ่านช่องเพิ่มของชุดการบรรจุจาก request (16/12/2569) → $extra ของ mergeRows / appendRows
     * ชื่อช่อง: pack_grade[] / pack_weight_warehouse[] / pack_weight_unit[] — ใส่ key เฉพาะช่องที่ส่งมา
     * เกรดรับเฉพาะค่าใน config('planning.packing_grades') + ค่าเดิมที่ฟอร์มแสดงเป็น "(ค่าเดิม)" (ตรวจความยาวใน rowData)
     */
    public static function extraFromRequest($request): array
    {
        $extra = [];
        if ($request->has('pack_grade')) {
            $extra['grade'] = (array) $request->input('pack_grade', []);
        }
        if ($request->has('pack_weight_warehouse')) {
            $extra['weight_warehouse'] = (array) $request->input('pack_weight_warehouse', []);
        }
        if ($request->has('pack_weight_unit')) {
            $extra['weight_unit'] = (array) $request->input('pack_weight_unit', []);
        }

        return $extra;
    }

    private static function number($raw): ?float
    {
        $raw = str_replace(',', '', trim((string) $raw));

        return ($raw !== '' && is_numeric($raw)) ? (float) $raw : null;
    }

    // ผลรวมน้ำหนักบรรจุทุกแถวของ planning (null = ไม่มีแถวไหนมีน้ำหนัก)
    public static function totalWeight($planning_id): ?float
    {
        $hasWeight = static::where('planning_id', $planning_id)->whereNotNull('weight_packing')->exists();

        return $hasWeight
            ? (float) static::where('planning_id', $planning_id)->sum('weight_packing')
            : null;
    }
}
