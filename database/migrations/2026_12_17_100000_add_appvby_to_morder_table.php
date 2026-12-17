<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * เพิ่มคอลัมน์ morder.appvBy — รหัสพนักงาน (emp.empno) ผู้อนุมัติใบสั่งซื้อ (17/12/2569 ตามที่ผู้ใช้สั่ง)
 * เขียนจาก OrderApprovalController::approve() (รหัสที่กรอกตอนกดอนุมัติ) · ใช้พิมพ์ชื่อผู้อนุมัติในใบทบทวนคำสั่งซื้อ
 * ใบที่อนุมัติก่อนวันนี้ = NULL
 */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('morder', 'appvBy')) {
            Schema::table('morder', function (Blueprint $table) {
                $table->string('appvBy', 4)->nullable();
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('morder', 'appvBy')) {
            Schema::table('morder', function (Blueprint $table) {
                $table->dropColumn('appvBy');
            });
        }
    }
};
