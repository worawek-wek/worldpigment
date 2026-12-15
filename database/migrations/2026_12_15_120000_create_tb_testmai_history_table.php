<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // ประวัติการแก้ไขใบเทส (access_testmai) — 15/12/2569 (แบบ tb_pdprice_history)
        // 1 แถว = 1 ครั้งที่ เพิ่ม / แก้ไข / ลบ / นำเข้า
        // ตารางมี 25 คอลัมน์ จึงเก็บค่าที่เปลี่ยนเป็น JSON ใน `changes`: {"คอลัมน์": [ค่าเดิม, ค่าใหม่]}
        //   เพิ่ม = ทุกช่องที่มีค่า (เดิม null) · ลบ = ทุกช่องที่มีค่า (ใหม่ null) · แก้ไข = เฉพาะช่องที่เปลี่ยน
        // เก็บ TestNo ก่อน/หลังแยก ไว้ค้นหา · ไม่ผูก foreign key — ใบที่ถูกลบยังดูประวัติได้
        if (Schema::hasTable('tb_testmai_history')) {
            return;
        }

        Schema::create('tb_testmai_history', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('testmai_id')->nullable()->index();
            $table->string('action', 10);                       // create / update / delete
            $table->string('old_TestNo', 20)->nullable()->index();
            $table->string('new_TestNo', 20)->nullable()->index();
            $table->text('changes')->nullable();                // JSON {col: [old, new]}
            $table->string('changed_by_type', 5)->nullable();   // emp / user
            $table->string('changed_by', 20)->nullable();       // emp.empno หรือ users.id
            $table->string('changed_by_name', 150)->nullable(); // ชื่อ ณ ตอนที่ทำ (+ " (นำเข้าไฟล์ …)")
            $table->dateTime('changed_at')->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('tb_testmai_history');
    }
};
