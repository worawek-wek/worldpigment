<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // ประวัติการแก้ไขราคาทุน (pdprice) — 15/12/2569 (มิเรอร์จาก tb_color_rate_history)
        // 1 แถว = 1 ครั้งที่ เพิ่ม / แก้ไข / ลบ พร้อมค่าก่อน-หลัง และผู้ทำ
        // เก็บทั้ง pdprice_id และรหัสก่อน/หลัง เพราะหน้าแก้ไขเปลี่ยนรหัสสินค้าได้
        // ไม่ผูก foreign key — แถวที่ถูกลบไปแล้วยังต้องดูประวัติได้
        if (Schema::hasTable('tb_pdprice_history')) {
            return;
        }

        Schema::create('tb_pdprice_history', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('pdprice_id')->nullable()->index();
            $table->string('action', 10);                       // create / update / delete
            $table->string('old_PdCode', 17)->nullable()->index();
            $table->string('new_PdCode', 17)->nullable()->index();
            $table->decimal('old_Price', 19, 4)->nullable();
            $table->decimal('new_Price', 19, 4)->nullable();
            $table->string('changed_by_type', 5)->nullable();   // emp / user
            $table->string('changed_by', 20)->nullable();       // emp.empno หรือ users.id
            $table->string('changed_by_name', 150)->nullable(); // ชื่อ ณ ตอนที่ทำ
            $table->dateTime('changed_at')->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('tb_pdprice_history');
    }
};
