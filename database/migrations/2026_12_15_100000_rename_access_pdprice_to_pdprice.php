<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * เปลี่ยนชื่อตารางราคาทุน access_pdprice → pdprice (15/12/2569 ตามที่ผู้ใช้สั่ง)
 *
 * ตาราง pdprice เดิม (legacy จาก dump ลูกค้า, ไม่มีโค้ดใช้) ถูกลบไปแล้วในวันเดียวกัน
 * สำรองไว้ที่ storage/app/db-backup-691215/pdprice-before-drop.sql
 *
 * idempotent: เปลี่ยนชื่อเฉพาะเมื่อมี access_pdprice และยังไม่มี pdprice
 * ถ้ามี pdprice อยู่แล้ว (เช่น import public/sql/pdprice.sql ทับ) จะไม่ทำอะไร
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('access_pdprice') && !Schema::hasTable('pdprice')) {
            Schema::rename('access_pdprice', 'pdprice');
        }
    }

    public function down()
    {
        if (Schema::hasTable('pdprice') && !Schema::hasTable('access_pdprice')) {
            Schema::rename('pdprice', 'access_pdprice');
        }
    }
};
