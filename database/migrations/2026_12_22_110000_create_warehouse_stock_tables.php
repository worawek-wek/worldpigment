<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบคลังสินค้า — แกนสต๊อก (22/12/2569) · เขียนผ่าน App\Services\WhStock เท่านั้น
 *   tb_wh_doc_run    เลขรันเอกสารต่อคำนำหน้า+เดือน (ล็อกแถวตอนออกเลข)
 *   tb_wh_doc        หัวเอกสาร (รับ / เบิก / ย้าย / ปรับปรุง ใช้ตารางเดียวกัน แยกด้วย movement_code)
 *   tb_wh_doc_line   รายการในเอกสาร
 *   tb_wh_lot        ชั้นต้นทุน FIFO — รับเข้า 1 รายการ = 1 ชั้น (Lot No. เดียวกันรับ 2 ครั้ง = 2 ชั้น)
 *   tb_wh_stock      ยอดคงเหลือปัจจุบัน ต่อ ชั้นต้นทุน + คลัง + จุดเก็บ
 *   tb_wh_movement   สมุดเคลื่อนไหว เพิ่มอย่างเดียว ไม่แก้ไม่ลบ (ยกเลิกเอกสาร = เพิ่มรายการกลับด้าน)
 * location_id = 0 คือไม่ระบุจุดเก็บ (ไม่ใช้ NULL เพราะ unique index ไม่กัน NULL ซ้ำ)
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('tb_wh_doc_run')) {
            Schema::create('tb_wh_doc_run', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->string('run_key', 20)->primary();   // เช่น RO6912
                $table->unsignedInteger('last_no')->default(0);
            });
        }

        if (!Schema::hasTable('tb_wh_doc')) {
            Schema::create('tb_wh_doc', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->string('doc_no', 30)->unique();
                $table->string('doc_group', 10)->index();       // คำนำหน้า = หน้าที่สร้างเอกสาร (RO = รับเข้าอื่น ๆ)
                $table->string('movement_code', 20)->index();   // tb_wh_movement_type.code
                $table->date('doc_date')->index();
                $table->string('ref_no', 50)->nullable();
                $table->string('remark', 255)->nullable();
                $table->string('status', 10)->default('posted'); // posted / void
                $table->string('request_key', 40)->nullable()->unique(); // กันกดบันทึกซ้ำ
                $table->string('created_by_type', 10)->nullable();
                $table->string('created_by', 20)->nullable();
                $table->string('created_by_name', 150)->nullable();
                $table->string('void_by_name', 150)->nullable();
                $table->dateTime('void_at')->nullable();
                $table->string('void_reason', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tb_wh_doc_line')) {
            Schema::create('tb_wh_doc_line', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('doc_id');
                $table->unsignedInteger('line_no');
                $table->unsignedBigInteger('item_id');
                $table->string('lot_no', 50)->nullable();
                $table->unsignedBigInteger('warehouse_id');
                $table->unsignedBigInteger('location_id')->default(0);
                $table->decimal('qty', 15, 3);
                $table->decimal('bag_weight', 12, 3)->nullable();
                $table->decimal('unit_cost', 19, 4)->default(0);
                $table->decimal('amount', 19, 4)->default(0);
                $table->string('remark', 255)->nullable();

                $table->foreign('doc_id')->references('id')->on('tb_wh_doc');
                $table->foreign('item_id')->references('id')->on('tb_wh_item');
                $table->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
            });
        }

        if (!Schema::hasTable('tb_wh_lot')) {
            Schema::create('tb_wh_lot', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('item_id');
                $table->string('lot_no', 50)->nullable()->index();
                $table->date('received_date');
                $table->unsignedBigInteger('doc_line_id')->nullable();
                $table->decimal('qty_in', 15, 3);
                $table->decimal('unit_cost', 19, 4)->default(0);
                $table->decimal('bag_weight', 12, 3)->nullable();   // น้ำหนักต่อถุง ณ วันรับ
                $table->timestamp('created_at')->nullable();

                $table->index(['item_id', 'received_date', 'id']);  // ลำดับ FIFO
                $table->foreign('item_id')->references('id')->on('tb_wh_item');
            });
        }

        if (!Schema::hasTable('tb_wh_stock')) {
            Schema::create('tb_wh_stock', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('lot_id');
                $table->unsignedBigInteger('item_id')->index();
                $table->unsignedBigInteger('warehouse_id');
                $table->unsignedBigInteger('location_id')->default(0);
                $table->decimal('qty', 15, 3)->default(0);

                $table->unique(['lot_id', 'warehouse_id', 'location_id']);
                $table->index(['warehouse_id', 'location_id']);
                $table->foreign('lot_id')->references('id')->on('tb_wh_lot');
                $table->foreign('item_id')->references('id')->on('tb_wh_item');
                $table->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
            });
        }

        if (!Schema::hasTable('tb_wh_movement')) {
            Schema::create('tb_wh_movement', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->date('move_date');
                $table->unsignedBigInteger('doc_id');
                $table->unsignedBigInteger('doc_line_id')->nullable();
                $table->string('movement_code', 20);
                $table->char('is_void', 1)->default('N');           // Y = รายการกลับด้านจากการยกเลิกเอกสาร
                $table->unsignedBigInteger('item_id');
                $table->unsignedBigInteger('lot_id');
                $table->unsignedBigInteger('warehouse_id');
                $table->unsignedBigInteger('location_id')->default(0);
                $table->decimal('qty', 15, 3);                      // + เข้า / − ออก
                $table->decimal('unit_cost', 19, 4)->default(0);
                $table->decimal('amount', 19, 4)->default(0);
                $table->timestamp('created_at')->nullable();

                $table->index(['item_id', 'move_date', 'id']);      // Stock Card
                $table->index(['warehouse_id', 'location_id']);
                $table->foreign('doc_id')->references('id')->on('tb_wh_doc');
                $table->foreign('item_id')->references('id')->on('tb_wh_item');
                $table->foreign('lot_id')->references('id')->on('tb_wh_lot');
                $table->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
            });
        }
    }

    public function down()
    {
        foreach (['tb_wh_movement', 'tb_wh_stock', 'tb_wh_lot', 'tb_wh_doc_line', 'tb_wh_doc', 'tb_wh_doc_run'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
