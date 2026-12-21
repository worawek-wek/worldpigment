<?php

namespace App\Services;

use App\Models\ColorRate;
use App\Models\ColorRateHistory;
use App\Models\Emp;

/**
 * เขียนตารางกลุ่มราคา `zcolorrate` + ประวัติ `tb_color_rate_history` (21/12/2569)
 *
 * ใช้ร่วม 2 ที่ ให้ประวัติหน้าตาเหมือนกันทุกช่อง:
 *   - เมนู "จัดการกลุ่มราคา" (ColorRateController)
 *   - ฟอร์ม MK ขออนุมัติราคาพิเศษ โหมดอนุมัติ (PriceApprovalController::saveColorRate)
 * $source = ข้อความต่อท้ายชื่อผู้ทำในประวัติ (บอกว่าแก้มาจากที่ไหน) · null = ไม่ต่อท้าย
 *
 * ⚠ zcolorrate เป็น MyISAM ⇒ ไม่มีทรานแซกชันครอบการเขียนราคา + ประวัติ
 */
class ColorRateService
{
    /**
     * เพิ่ม ($isNew) หรือแก้ไขแถวของ $colorno — $data = rate_A / rate_B / rate_C / RDate
     * คืน [status, message, ColorRate|null] (status 200 / 404 / 422)
     */
    public static function save(string $colorno, bool $isNew, array $data, ?string $source = null): array
    {
        if ($isNew) {
            // colorno เป็น PK — insert ซ้ำจะได้ SQL error ดิบ ๆ
            if (ColorRate::where('colorno', $colorno)->exists()) {
                return [422, 'รหัสสินค้า '.$colorno.' มีอยู่ในตารางกลุ่มราคาแล้ว', null];
            }
            $item = ColorRate::create(['colorno' => $colorno] + $data);
            self::logHistory('create', $colorno, null, $item, $source);

            return [200, 'เพิ่มข้อมูลสำเร็จ', $item];
        }

        $item = ColorRate::find($colorno);
        if (!$item) {
            return [404, 'ไม่พบรหัสสินค้า '.$colorno, null];
        }
        $before = clone $item;   // ค่าก่อนแก้ — เก็บลงประวัติ
        $item->forceFill($data)->save();
        self::logHistory('update', $colorno, $before, $item, $source);

        return [200, 'แก้ไขข้อมูลสำเร็จ', $item];
    }

    /**
     * บันทึกประวัติ 1 แถว — $before / $after เป็น ColorRate (null = ไม่มี: เพิ่มใหม่ไม่มี before, ลบไม่มี after)
     * แก้ไขแต่ค่าไม่เปลี่ยนเลย = ไม่บันทึก (กันประวัติรกจากการกดบันทึกเฉย ๆ)
     */
    public static function logHistory(string $action, string $colorno, ?ColorRate $before, ?ColorRate $after, ?string $source = null): void
    {
        $pick = function (?ColorRate $r, string $prefix) {
            return [
                $prefix.'rate_A' => $r ? self::numOrNull($r->rate_A) : null,
                $prefix.'rate_B' => $r ? self::numOrNull($r->rate_B) : null,
                $prefix.'rate_C' => $r ? self::numOrNull($r->rate_C) : null,
                $prefix.'RDate'  => ($r && $r->RDate) ? date('Y-m-d H:i:s', strtotime($r->RDate)) : null,
            ];
        };

        $old = $pick($before, 'old_');
        $new = $pick($after, 'new_');

        if ($action === 'update' && array_values($old) === array_values($new)) {
            return;
        }

        // ผู้ทำ — ระบบมีบัญชี 2 แบบ (emp = พนักงาน, user = admin) · เก็บชื่อ ณ ตอนนั้นไว้ด้วย
        $account = AccessControl::currentAccount();
        $byType = $by = $byName = null;
        if ($account instanceof Emp) {
            $byType = 'emp';
            $by     = $account->empno;
            $byName = trim($account->empname.' '.$account->empsur) ?: $account->empno;
        } elseif ($account) {
            $byType = 'user';
            $by     = (string) $account->id;
            $byName = $account->name;
        }
        if ($source !== null && $source !== '') {
            $byName = trim(($byName ?? '').' '.$source);
        }

        ColorRateHistory::create([
            'colorno'         => $colorno,
            'action'          => $action,
            'changed_by_type' => $byType,
            'changed_by'      => $by,
            'changed_by_name' => $byName !== null ? mb_substr($byName, 0, 150) : null,
            'changed_at'      => now(),
        ] + $old + $new);
    }

    /** ค่าว่าง → null, ไม่งั้นเป็น float (ตัดคอมมาให้ด้วย) */
    public static function numOrNull($v): ?float
    {
        $v = str_replace(',', '', trim((string) $v));

        return ($v === '' || !is_numeric($v)) ? null : (float) $v;
    }
}
