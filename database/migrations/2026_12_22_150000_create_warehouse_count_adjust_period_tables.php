<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบคลังสินค้า — ตรวจนับ / ปรับปรุงยอด / ปิดงวด (22/12/2569)
 *   tb_wh_adjust(_line)   ใบขอปรับปรุงยอด: pending → approved (เกิดเอกสาร AJ ใน tb_wh_doc) / rejected
 *   tb_wh_count(_line)    ใบตรวจนับ: counting → done (ผลต่างกลายเป็นใบขอปรับปรุง) / cancelled
 *   tb_wh_period_lock     แถวเดียว id = 1 · closed_to = วันสุดท้ายของงวดที่ปิดแล้ว (ใช้ล็อกกันบันทึกพร้อมกับปิดงวด)
 *   tb_wh_period_log      ประวัติปิด / เปิดงวด
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('tb_wh_adjust')) {
            Schema::create('tb_wh_adjust', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->string('adjust_no', 30)->unique();
                $t->date('adjust_date')->index();
                $t->string('reason', 50);
                $t->string('remark', 255)->nullable();
                $t->string('status', 10)->default('pending')->index();
                $t->unsignedBigInteger('count_id')->nullable()->index();
                $t->string('request_key', 40)->nullable()->unique();
                $this->actor($t);
                $t->string('decided_by_name', 150)->nullable();
                $t->dateTime('decided_at')->nullable();
                $t->string('decide_remark', 255)->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('tb_wh_adjust_line')) {
            Schema::create('tb_wh_adjust_line', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->unsignedBigInteger('adjust_id')->index();
                $t->unsignedInteger('line_no');
                $t->unsignedBigInteger('item_id');
                $t->unsignedBigInteger('lot_id')->nullable();       // ว่าง = เปิดชั้นต้นทุนใหม่ (ปรับเพิ่มเท่านั้น)
                $t->string('lot_no', 50)->nullable();
                $t->string('grade', 20)->nullable();
                $t->unsignedBigInteger('warehouse_id');
                $t->unsignedBigInteger('location_id')->default(0);
                $t->decimal('qty', 15, 3);                          // ผลต่าง + เพิ่ม / − ลด
                $t->decimal('unit_cost', 19, 4)->default(0);
                $t->decimal('bag_weight', 12, 3)->nullable();
                $t->foreign('adjust_id')->references('id')->on('tb_wh_adjust');
                $t->foreign('item_id')->references('id')->on('tb_wh_item');
                $t->foreign('lot_id')->references('id')->on('tb_wh_lot');
                $t->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
            });
        }
        if (!Schema::hasTable('tb_wh_count')) {
            Schema::create('tb_wh_count', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->string('count_no', 30)->unique();
                $t->date('count_date')->index();
                $t->unsignedBigInteger('warehouse_id');
                $t->unsignedBigInteger('location_id')->nullable();  // ว่าง = ทั้งคลัง · 0 = ที่ไม่ระบุจุดเก็บ
                $t->string('item_type', 5)->nullable();
                $t->string('remark', 255)->nullable();
                $t->string('status', 10)->default('counting')->index();
                $t->unsignedBigInteger('adjust_id')->nullable();
                $t->string('request_key', 40)->nullable()->unique();
                $this->actor($t);
                $t->string('done_by_name', 150)->nullable();
                $t->dateTime('done_at')->nullable();
                $t->timestamps();
                $t->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
            });
        }
        if (!Schema::hasTable('tb_wh_count_line')) {
            Schema::create('tb_wh_count_line', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->unsignedBigInteger('count_id')->index();
                $t->unsignedBigInteger('item_id');
                $t->string('lot_no', 50)->nullable();
                $t->string('grade', 20)->nullable();
                $t->unsignedBigInteger('location_id')->default(0);
                $t->decimal('bag_weight', 12, 3)->nullable();
                $t->decimal('system_qty', 15, 3)->default(0);       // ยอดระบบตอนสร้างใบ
                $t->decimal('counted_qty', 15, 3)->nullable();      // ว่าง = ยังไม่ได้นับ
                $t->char('is_extra', 1)->default('N');              // Y = พบของที่ไม่มีในระบบ ณ จุดนั้น
                $t->foreign('count_id')->references('id')->on('tb_wh_count');
                $t->foreign('item_id')->references('id')->on('tb_wh_item');
            });
        }
        if (!Schema::hasTable('tb_wh_period_log')) {
            Schema::create('tb_wh_period_log', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->char('period', 7)->index();                     // YYYY-MM
                $t->string('action', 10);                           // close / reopen
                $t->string('reason', 255)->nullable();
                $this->actor($t);
                $t->dateTime('created_at');
            });
        }
        if (!Schema::hasTable('tb_wh_period_lock')) {
            Schema::create('tb_wh_period_lock', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->unsignedTinyInteger('id')->primary();
                $t->date('closed_to')->nullable();
            });
        }
        DB::table('tb_wh_period_lock')->insertOrIgnore(['id' => 1]);
    }

    private function actor(Blueprint $t): void
    {
        $t->string('created_by_type', 10)->nullable();
        $t->string('created_by', 20)->nullable();
        $t->string('created_by_name', 150)->nullable();
    }

    public function down()
    {
        foreach (['tb_wh_count_line', 'tb_wh_count', 'tb_wh_adjust_line', 'tb_wh_adjust', 'tb_wh_period_log', 'tb_wh_period_lock'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
