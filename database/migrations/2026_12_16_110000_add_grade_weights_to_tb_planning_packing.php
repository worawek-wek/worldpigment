<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // ชุดการบรรจุ: เพิ่ม เกรด / นน.เข้าคลัง / นน.ต่อหน่วย (16/12/2569 ตามที่ผู้ใช้สั่ง)
        // ตั้งชื่อขึ้นต้น pack_ กันสับสนกับ weight_warehouse ของการ์ดการเข้าคลัง (tb_planning_warehouse)
        Schema::table('tb_planning_packing', function (Blueprint $table) {
            if (!Schema::hasColumn('tb_planning_packing', 'pack_grade')) {
                $table->string('pack_grade', 20)->nullable()->after('weight_packing');
            }
            if (!Schema::hasColumn('tb_planning_packing', 'pack_weight_warehouse')) {
                $table->decimal('pack_weight_warehouse', 20, 6)->nullable()->after('pack_grade');
            }
            if (!Schema::hasColumn('tb_planning_packing', 'pack_weight_unit')) {
                $table->decimal('pack_weight_unit', 20, 6)->nullable()->after('pack_weight_warehouse');
            }
        });
    }

    public function down()
    {
        Schema::table('tb_planning_packing', function (Blueprint $table) {
            foreach (['pack_weight_unit', 'pack_weight_warehouse', 'pack_grade'] as $col) {
                if (Schema::hasColumn('tb_planning_packing', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
