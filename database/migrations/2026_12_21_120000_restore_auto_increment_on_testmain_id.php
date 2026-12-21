<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * คืน AUTO_INCREMENT ให้ testmain.id (21/12/2569)
 *
 * import ทับตาราง testmain แล้ว id เหลือเป็น `int unsigned NOT NULL DEFAULT 0`
 * ⇒ เพิ่มใบใหม่ได้ id = 0 ใบแรก ใบถัดไปชน PRIMARY KEY (Duplicate entry '0')
 * แถวที่ได้ id = 0 ไปแล้วถูกย้ายไปเป็น MAX(id) + 1 ก่อน ALTER
 * idempotent — มี AUTO_INCREMENT อยู่แล้ว = ไม่ทำอะไร
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('testmain') || !Schema::hasColumn('testmain', 'id')) {
            return;
        }

        $col = DB::selectOne(
            "SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'testmain' AND COLUMN_NAME = 'id'"
        );
        if ($col && stripos((string) $col->EXTRA, 'auto_increment') !== false) {
            return;
        }

        if (DB::table('testmain')->where('id', 0)->exists()) {
            $next = (int) DB::table('testmain')->max('id') + 1;
            DB::table('testmain')->where('id', 0)->update(['id' => $next]);
        }

        DB::statement('ALTER TABLE `testmain` MODIFY `id` INT UNSIGNED NOT NULL AUTO_INCREMENT');
    }

    public function down()
    {
        // ไม่ถอด AUTO_INCREMENT คืน — สถานะเดิมคือข้อมูลเสีย
    }
};
