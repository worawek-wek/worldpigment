<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบคลังสินค้า — ย้าย / จอง / จ่ายสินค้าออก (22/12/2569)
 *   tb_wh_doc.orderno                      ใบจ่ายผูกกับใบสั่งซื้อ (morder.Orderno)
 *   tb_wh_doc_line.order_line              รายการในใบสั่งซื้อ (suborder.Runno)
 *   tb_wh_doc_line.to_warehouse_id/to_location_id   ปลายทางของการย้าย
 *   tb_wh_reservation                      การจอง 1 แถว = 1 ชั้นต้นทุนของ 1 รายการสั่งซื้อ · ค้าง = qty − qty_out − qty_released
 *   tb_wh_reservation_use                  ใบจ่ายไหนใช้การจองไปเท่าไร (ยกเลิกใบจ่าย = คืนการจอง)
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('tb_wh_doc', 'orderno')) {
            Schema::table('tb_wh_doc', fn (Blueprint $t) => $t->string('orderno', 15)->nullable()->index()->after('planning_id'));
        }
        if (!Schema::hasColumn('tb_wh_doc_line', 'order_line')) {
            Schema::table('tb_wh_doc_line', function (Blueprint $t) {
                $t->integer('order_line')->nullable()->index()->after('ref_no');
                $t->unsignedBigInteger('to_warehouse_id')->nullable()->after('location_id');
                $t->unsignedBigInteger('to_location_id')->nullable()->after('to_warehouse_id');
            });
        }

        if (!Schema::hasTable('tb_wh_reservation')) {
            Schema::create('tb_wh_reservation', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->string('orderno', 15)->index();
                $table->integer('order_line');
                $table->unsignedBigInteger('item_id')->index();
                $table->unsignedBigInteger('lot_id')->index();
                $table->decimal('qty', 15, 3);
                $table->decimal('qty_out', 15, 3)->default(0);
                $table->decimal('qty_released', 15, 3)->default(0);
                $table->string('remark', 255)->nullable();
                $table->string('request_key', 40)->nullable()->index();
                $table->string('created_by_type', 10)->nullable();
                $table->string('created_by', 20)->nullable();
                $table->string('created_by_name', 150)->nullable();
                $table->string('released_by_name', 150)->nullable();
                $table->dateTime('released_at')->nullable();
                $table->string('release_reason', 255)->nullable();
                $table->timestamps();
                $table->foreign('item_id')->references('id')->on('tb_wh_item');
                $table->foreign('lot_id')->references('id')->on('tb_wh_lot');
            });
        }
        if (!Schema::hasTable('tb_wh_reservation_use')) {
            Schema::create('tb_wh_reservation_use', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('doc_id')->index();
                $table->unsignedBigInteger('reservation_id');
                $table->decimal('qty', 15, 3);
                $table->foreign('reservation_id')->references('id')->on('tb_wh_reservation');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('tb_wh_reservation_use');
        Schema::dropIfExists('tb_wh_reservation');
        foreach (['tb_wh_doc' => ['orderno'], 'tb_wh_doc_line' => ['order_line', 'to_warehouse_id', 'to_location_id']] as $name => $cols) {
            foreach ($cols as $c) {
                if (Schema::hasColumn($name, $c)) {
                    Schema::table($name, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
