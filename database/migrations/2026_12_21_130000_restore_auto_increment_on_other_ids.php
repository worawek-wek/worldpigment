<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * คืน AUTO_INCREMENT ให้ id ของ tb_planning_packing / tb_work_shift / users (21/12/2569)
 *
 * ตรวจพบพร้อม testmain.id — คอลัมน์ id เป็น PK แต่ไม่มี AUTO_INCREMENT
 * ⇒ insert ที่ไม่ส่ง id ได้ 0 แถวแรก แถวถัดไปชน PRIMARY KEY
 * แถวที่ได้ id = 0 ไปแล้วถูกย้ายไปเป็น MAX(id) + 1 ก่อน ALTER
 * คงชนิดคอลัมน์เดิม (อ่านจาก information_schema) · idempotent
 */
return new class extends Migration
{
    private const TABLES = ['tb_planning_packing', 'tb_work_shift', 'users'];

    public function up()
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'id')) {
                continue;
            }

            $col = DB::selectOne(
                "SELECT COLUMN_TYPE, EXTRA FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'id'",
                [$table]
            );
            if (!$col || stripos((string) $col->EXTRA, 'auto_increment') !== false) {
                continue;
            }

            if (DB::table($table)->where('id', 0)->exists()) {
                $next = (int) DB::table($table)->max('id') + 1;
                DB::table($table)->where('id', 0)->update(['id' => $next]);
            }

            DB::statement("ALTER TABLE `{$table}` MODIFY `id` {$col->COLUMN_TYPE} NOT NULL AUTO_INCREMENT");
        }
    }

    public function down()
    {
        // ไม่ถอด AUTO_INCREMENT คืน — สถานะเดิมคือข้อมูลเสีย
    }
};
