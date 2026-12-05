<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบ Complaint & NCR → เมนูย่อย "สรุปสาเหตุ" (06/12/2569 ตามที่ผู้ใช้สั่ง)
 * master ของช่องสรุปสาเหตุในฟอร์ม NC (nc.CauseType เก็บเป็นข้อความเหมือนเดิม ไม่ใช่ FK)
 * idempotent · ข้อมูลตั้งต้น A–I (รหัสที่ข้อมูลเดิมใช้) ชื่อยังว่าง — ผู้ใช้เติมเองที่หน้าสรุปสาเหตุ
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('tb_complaint_cause')) {
            Schema::create('tb_complaint_cause', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 255)->nullable();
                $table->integer('sort')->default(0)->index();
                $table->char('is_active', 1)->default('Y');
                $table->timestamps();
            });
        }

        $now = now();
        foreach (range('A', 'I') as $i => $code) {
            if (!DB::table('tb_complaint_cause')->where('code', $code)->exists()) {
                DB::table('tb_complaint_cause')->insert([
                    'code' => $code, 'name' => null, 'sort' => $i + 1, 'is_active' => 'Y',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('tb_complaint_cause');
    }
};
