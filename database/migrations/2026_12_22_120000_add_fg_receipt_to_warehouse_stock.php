<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบคลังสินค้า — รับสินค้าสำเร็จรูปจากการผลิต (22/12/2569)
 *   tb_wh_lot.grade / tb_wh_doc_line.grade   เกรดของสินค้า (จาก tb_planning_warehouse.warehouse_grade)
 *   tb_wh_doc_line.ref_no                    อ้างอิงระดับรายการ (เลขที่ใบเบิก Red Bill)
 *   tb_wh_fg_receipt                         สถานะของแถวเข้าคลังในแผนผลิต (received / skipped)
 *     PK = id ของ tb_planning_warehouse → รับซ้ำไม่ได้แม้กดพร้อมกัน · ยกเลิกเอกสาร = ลบแถว รับใหม่ได้
 */
return new class extends Migration
{
    public function up()
    {
        foreach (['tb_wh_lot' => 'lot_no', 'tb_wh_doc_line' => 'lot_no'] as $name => $after) {
            if (!Schema::hasColumn($name, 'grade')) {
                Schema::table($name, fn (Blueprint $t) => $t->string('grade', 20)->nullable()->after($after));
            }
        }
        if (!Schema::hasColumn('tb_wh_doc_line', 'ref_no')) {
            Schema::table('tb_wh_doc_line', fn (Blueprint $t) => $t->string('ref_no', 50)->nullable()->after('amount'));
        }

        if (!Schema::hasTable('tb_wh_fg_receipt')) {
            Schema::create('tb_wh_fg_receipt', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->unsignedBigInteger('planning_warehouse_id')->primary();
                $table->string('status', 10);                               // received / skipped
                $table->unsignedBigInteger('doc_line_id')->nullable()->index();
                $table->string('reason', 255)->nullable();                  // เหตุผลที่ไม่รับ
                $table->string('by_name', 150)->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('tb_wh_fg_receipt');
        foreach (['tb_wh_lot' => ['grade'], 'tb_wh_doc_line' => ['grade', 'ref_no']] as $name => $cols) {
            foreach ($cols as $c) {
                if (Schema::hasColumn($name, $c)) {
                    Schema::table($name, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
