<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // การเข้าคลัง: เพิ่ม "เกรด" (18/12/2569 ตามที่ผู้ใช้สั่ง) — ตัวเลือกชุดเดียวกับชุดการบรรจุ config('planning.packing_grades')
        if (Schema::hasTable('tb_planning_warehouse') && !Schema::hasColumn('tb_planning_warehouse', 'warehouse_grade')) {
            Schema::table('tb_planning_warehouse', function (Blueprint $table) {
                $table->string('warehouse_grade', 20)->nullable()->after('weight_warehouse');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('tb_planning_warehouse', 'warehouse_grade')) {
            Schema::table('tb_planning_warehouse', function (Blueprint $table) {
                $table->dropColumn('warehouse_grade');
            });
        }
    }
};
