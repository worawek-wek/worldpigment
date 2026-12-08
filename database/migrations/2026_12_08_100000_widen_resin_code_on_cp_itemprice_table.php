<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ขยายรหัสเม็ด #1/#2 ของฟอร์มตรวจราคาเม็ด CP (cp_itemprice) varchar(20) → varchar(50)
 * 08/12/2569 ตามที่ผู้ใช้สั่ง — ตาราง legacy MyISAM จึงใช้ raw SQL (ไม่มี doctrine/dbal)
 * idempotent: ข้ามคอลัมน์ที่กว้างพอแล้ว · down() ไม่หดกลับ (กันข้อมูลที่ยาวเกิน 20 ถูกตัด)
 */
return new class extends Migration
{
    private const COLUMNS = ['Resin1Code', 'Resin2Code'];

    private const LENGTH = 50;

    public function up(): void
    {
        if (!Schema::hasTable('cp_itemprice')) {
            return;
        }

        foreach (self::COLUMNS as $col) {
            $info = DB::selectOne('SHOW COLUMNS FROM cp_itemprice WHERE Field = ?', [$col]);
            if (!$info) {
                continue;
            }
            if (preg_match('/varchar\((\d+)\)/i', $info->Type, $m) && (int) $m[1] >= self::LENGTH) {
                continue;
            }
            DB::statement('ALTER TABLE cp_itemprice MODIFY `'.$col.'` VARCHAR('.self::LENGTH.') NULL');
        }
    }

    public function down(): void
    {
        // ไม่หดกลับ — ข้อมูลที่ยาวเกิน 20 ตัวจะถูกตัด
    }
};
