<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ระบบคลังสินค้า — ตาราง master ของเมนู "ตั้งค่าคลังสินค้า" (21/12/2569)
 *   tb_wh_warehouse      คลังสินค้า (รหัสคลัง เช่น WH1 / WH3 / WH4 / SMS)
 *   tb_wh_location       จุดเก็บในคลัง (คลัง → โซน → จุดเก็บ)
 *   tb_wh_unit           หน่วยนับ
 *   tb_wh_movement_type  ประเภทการเคลื่อนไหวสต๊อก (รับ / จ่าย / ย้าย / ปรับปรุง)
 *
 * InnoDB ทั้งหมด (ต้องใช้ทรานแซกชันตอนทำรายการสต๊อก) · idempotent ตามกติกาโปรเจกต์
 * ข้อมูลตั้งต้น: หน่วย KG / BAG และประเภทการเคลื่อนไหวของระบบ (is_system = Y — โค้ดจะอ้างด้วย code)
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('tb_wh_warehouse')) {
            Schema::create('tb_wh_warehouse', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 100);
                $table->string('wh_type', 10)->nullable();   // WhWarehouse::TYPES
                $table->string('remark', 255)->nullable();
                $table->integer('sort')->default(0)->index();
                $table->char('is_active', 1)->default('Y');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tb_wh_location')) {
            Schema::create('tb_wh_location', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->unsignedBigInteger('warehouse_id');
                $table->string('zone', 50)->nullable();
                $table->string('code', 30);
                $table->string('name', 100)->nullable();
                $table->string('remark', 255)->nullable();
                $table->integer('sort')->default(0);
                $table->char('is_active', 1)->default('Y');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['warehouse_id', 'code']);
                $table->index(['warehouse_id', 'sort']);
                $table->foreign('warehouse_id')->references('id')->on('tb_wh_warehouse');
            });
        }

        if (!Schema::hasTable('tb_wh_unit')) {
            Schema::create('tb_wh_unit', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 50);
                $table->tinyInteger('decimals')->default(0);     // ทศนิยมที่ใช้กรอก/แสดง
                $table->string('remark', 255)->nullable();
                $table->char('is_system', 1)->default('N');      // Y = ระบบใช้ ห้ามลบ/เปลี่ยนรหัส
                $table->integer('sort')->default(0);
                $table->char('is_active', 1)->default('Y');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('tb_wh_movement_type')) {
            Schema::create('tb_wh_movement_type', function (Blueprint $table) {
                $table->engine = 'InnoDB';
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('name', 100);
                $table->string('direction', 10);                 // IN / OUT / MOVE — WhMovementType::DIRECTIONS
                $table->char('need_approval', 1)->default('N');  // Y = ต้องอนุมัติก่อนมีผลกับสต๊อก
                $table->string('remark', 255)->nullable();
                $table->char('is_system', 1)->default('N');
                $table->integer('sort')->default(0);
                $table->char('is_active', 1)->default('Y');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        $now = now();

        // insertOrIgnore ด้วย code (unique) ⇒ รันซ้ำได้ ไม่ทับค่าที่ผู้ใช้แก้
        DB::table('tb_wh_unit')->insertOrIgnore([
            ['code' => 'KG',  'name' => 'กิโลกรัม', 'decimals' => 3, 'remark' => 'หน่วยหลักของสต๊อก — เศษถุงบันทึกเป็น กก.', 'is_system' => 'Y', 'sort' => 1, 'is_active' => 'Y', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'BAG', 'name' => 'ถุง',      'decimals' => 0, 'remark' => 'น้ำหนักต่อถุงกำหนดแยกตามสินค้า',          'is_system' => 'Y', 'sort' => 2, 'is_active' => 'Y', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $types = [
            // code,         ชื่อ,                              ทิศทาง, อนุมัติ
            ['RCV_PO',       'รับเข้าจากใบสั่งซื้อ (PO)',         'IN',   'N'],
            ['RCV_FG',       'รับสินค้าสำเร็จรูปจากการผลิต',     'IN',   'N'],
            ['RCV_OPEN',     'ยอดยกมาเริ่มระบบ',                 'IN',   'N'],
            ['RCV_CUST',     'สินค้าคืนจากลูกค้า',               'IN',   'N'],
            ['RCV_OTHER',    'รับเข้าอื่น ๆ',                    'IN',   'N'],
            ['ISSUE_PROD',   'เบิกเข้าผลิต',                     'OUT',  'N'],
            ['RETURN_PROD',  'คืนเข้าคลังจากการผลิต',            'IN',   'N'],
            ['DISPATCH',     'จ่ายสินค้าออก (ส่งลูกค้า)',         'OUT',  'N'],
            ['TRANSFER',     'ย้ายคลัง / ย้ายจุดเก็บ',            'MOVE', 'N'],
            ['ADJ_IN',       'ปรับปรุงยอด — เพิ่ม',              'IN',   'Y'],
            ['ADJ_OUT',      'ปรับปรุงยอด — ลด',                 'OUT',  'Y'],
        ];
        $rows = [];
        foreach ($types as $i => [$code, $name, $dir, $appr]) {
            $rows[] = [
                'code' => $code, 'name' => $name, 'direction' => $dir, 'need_approval' => $appr,
                'is_system' => 'Y', 'sort' => $i + 1, 'is_active' => 'Y',
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('tb_wh_movement_type')->insertOrIgnore($rows);
    }

    public function down()
    {
        Schema::dropIfExists('tb_wh_movement_type');
        Schema::dropIfExists('tb_wh_unit');
        Schema::dropIfExists('tb_wh_location');
        Schema::dropIfExists('tb_wh_warehouse');
    }
};
