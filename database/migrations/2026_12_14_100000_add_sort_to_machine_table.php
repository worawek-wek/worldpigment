<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * เพิ่มคอลัมน์ `sort` (ลำดับแสดงผล) ให้ตาราง machine — ใช้ลากจัดลำดับในหน้า "จัดการเครื่องจักร"
 * ตามที่ผู้ใช้สั่ง (14/12/2569)
 *
 * ค่าตั้งต้น: ไล่เลข 1..N ตามลำดับเดิมของหน้า (แผนก → MBX → id) ให้หน้าตาไม่เปลี่ยนหลังรัน
 *
 * ⚠ ตาราง machine เป็น MyISAM (legacy) — ALTER จะ rebuild ตารางทั้งใบ (ตารางเล็ก ~100 แถว)
 */
return new class extends Migration
{
    public function up(): void
    {
        // DB ของลูกค้าเป็น database-first — ต้อง idempotent เสมอ
        if (!Schema::hasTable('machine') || Schema::hasColumn('machine', 'sort')) {
            return;
        }

        Schema::table('machine', function (Blueprint $table) {
            $table->integer('sort')->default(0)->after('group');
            $table->index('sort', 'machine_sort_index');
        });

        $ids = DB::table('machine')->orderBy('dept')->orderBy('MBX')->orderBy('id')->pluck('id');
        foreach ($ids as $i => $id) {
            DB::table('machine')->where('id', $id)->update(['sort' => $i + 1]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('machine') && Schema::hasColumn('machine', 'sort')) {
            Schema::table('machine', function (Blueprint $table) {
                $table->dropIndex('machine_sort_index');
                $table->dropColumn('sort');
            });
        }
    }
};
