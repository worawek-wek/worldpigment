<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // ประวัติการเปลี่ยนวันที่กำหนดทบทวน (tb_planning.senddate) พร้อมหมายเหตุ — 16/12/2569
        // 1 แถว = 1 ครั้งที่เปลี่ยน · เก็บคู่กับ senddate_log เดิม (คอลัมน์ comma ยังเขียนต่อเหมือนเดิม)
        // ไม่ผูก foreign key (แบบตาราง history อื่นในระบบ)
        if (Schema::hasTable('tb_planning_senddate_log')) {
            return;
        }

        Schema::create('tb_planning_senddate_log', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('planning_id')->index();
            $table->date('old_senddate')->nullable();
            $table->date('new_senddate')->nullable();
            $table->string('remark', 255)->nullable();          // หมายเหตุการเปลี่ยนแปลง
            $table->string('changed_by_type', 5)->nullable();   // emp / user
            $table->string('changed_by', 20)->nullable();       // emp.empno หรือ users.id
            $table->string('changed_by_name', 150)->nullable(); // ชื่อ ณ ตอนที่ทำ
            $table->dateTime('changed_at')->index();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('tb_planning_senddate_log');
    }
};
