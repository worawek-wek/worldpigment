<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบคลังสินค้า — ทะเบียนสินค้า / วัตถุดิบ (22/12/2569)
 * เฉพาะรหัสที่เก็บในคลังจริง (pdprice มีเกือบ 5 หมื่นรหัสและไม่มีชื่อ จึงไม่ใช้ตรง ๆ)
 * ต้นทุนไม่เก็บที่นี่ — ค่าตั้งต้นอ่านจาก pdprice สด ๆ ส่วนต้นทุนจริงจะอยู่กับ Lot ที่รับเข้า (FIFO)
 * ต้องรันหลัง 2026_12_21_100000_create_warehouse_setting_tables · idempotent
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('tb_wh_item')) {
            return;
        }

        Schema::create('tb_wh_item', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 255);
            $table->string('item_type', 10)->index();                 // WhItem::TYPES
            $table->unsignedBigInteger('unit_id');                    // หน่วยหลักที่เก็บยอดสต๊อก
            $table->decimal('bag_weight', 12, 3)->nullable();         // น้ำหนักต่อถุง (กก.) — ว่าง = ไม่นับเป็นถุง
            $table->unsignedBigInteger('warehouse_id')->nullable();   // คลังเริ่มต้นตอนรับเข้า
            $table->decimal('min_stock', 15, 3)->nullable();          // จุดเตือนของใกล้หมด (หน่วยหลัก)
            $table->string('source', 20)->nullable();                 // ที่มาตอนดึงจากตารางเดิม (WhItemSource::SOURCES) · ว่าง = เพิ่มเอง
            $table->string('remark', 255)->nullable();
            $table->char('is_active', 1)->default('Y');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('unit_id')->references('id')->on('tb_wh_unit');
            $table->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tb_wh_item');
    }
};
