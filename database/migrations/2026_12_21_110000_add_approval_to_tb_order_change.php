<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * อนุมัติการเลื่อนกำหนดส่ง (21/12/2569 ตามที่ผู้ใช้สั่ง)
 *
 * เลื่อนกำหนดส่งรายการเดิมเกิน 2 ครั้ง หรือเลื่อนเกิน 1 เดือนจากกำหนดส่งปัจจุบัน
 * → ใบเปลี่ยนแปลงเป็น "รออนุมัติ" (ยังไม่แตะ suborder.senddate) จนกว่าผู้บริหารกดอนุมัติที่หน้า /order
 *
 *   status          approved (ค่าเริ่มต้น — ใบเดิมทั้งหมด) · pending · rejected
 *   approval_reason เหตุที่ต้องขออนุมัติ (ระบบเขียน)
 *   approved_*      ผู้อนุมัติ/ไม่อนุมัติ (รหัสพนักงานที่กรอก) + เวลา + หมายเหตุ
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('tb_order_change', function (Blueprint $table) {
            if (!Schema::hasColumn('tb_order_change', 'status')) {
                $table->string('status', 10)->default('approved')->after('source')->index();
            }
            if (!Schema::hasColumn('tb_order_change', 'approval_reason')) {
                $table->string('approval_reason', 255)->nullable()->after('status');
            }
            if (!Schema::hasColumn('tb_order_change', 'approved_by')) {
                $table->string('approved_by', 20)->nullable()->after('created_by_name');
            }
            if (!Schema::hasColumn('tb_order_change', 'approved_by_name')) {
                $table->string('approved_by_name', 100)->nullable()->after('approved_by');
            }
            if (!Schema::hasColumn('tb_order_change', 'approved_at')) {
                $table->dateTime('approved_at')->nullable()->after('approved_by_name');
            }
            if (!Schema::hasColumn('tb_order_change', 'approve_remark')) {
                $table->string('approve_remark', 255)->nullable()->after('approved_at');
            }
        });
    }

    public function down()
    {
        Schema::table('tb_order_change', function (Blueprint $table) {
            foreach (['approve_remark', 'approved_at', 'approved_by_name', 'approved_by', 'approval_reason', 'status'] as $col) {
                if (Schema::hasColumn('tb_order_change', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
