<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ขยายช่อง "หมายเหตุ" 2 ช่อง (REM1 / REM2) และ "STD Revise" (STDrev) ของ `uprice` เป็น varchar(255)
 * 22/12/2569 ตามที่ผู้ใช้สั่ง — เดิม REM1/REM2 = 100 · STDrev = 50
 * ตาราง legacy MyISAM จึงใช้ raw SQL (ไม่มี doctrine/dbal) · รวมเป็น ALTER เดียว (rebuild ครั้งเดียว)
 * idempotent: ข้ามคอลัมน์ที่กว้างพอแล้ว · down() ไม่หดกลับ (กันข้อความยาวถูกตัด)
 */
return new class extends Migration
{
    private const COLUMNS = ['REM1', 'REM2', 'STDrev'];

    private const LENGTH = 255;

    public function up(): void
    {
        if (!Schema::hasTable('uprice')) {
            return;
        }

        $modify = [];
        foreach (self::COLUMNS as $col) {
            $info = DB::selectOne('SHOW COLUMNS FROM uprice WHERE Field = ?', [$col]);
            if (!$info || !preg_match('/^varchar\((\d+)\)/i', $info->Type, $m) || (int) $m[1] >= self::LENGTH) {
                continue;
            }
            $modify[] = 'MODIFY `'.$col.'` VARCHAR('.self::LENGTH.') NULL DEFAULT NULL';
        }

        if ($modify) {
            DB::statement('ALTER TABLE uprice '.implode(', ', $modify));
        }
    }

    public function down(): void
    {
        // ไม่หดกลับ — ข้อความที่ยาวเกินความกว้างเดิมจะถูกตัด
    }
};
