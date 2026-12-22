<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ระบบคลังสินค้า — ผูกใบเบิก / ใบคืนกับงานผลิต (tb_planning.id) (22/12/2569) · เอกสารอื่น = NULL */
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('tb_wh_doc', 'planning_id')) {
            Schema::table('tb_wh_doc', fn (Blueprint $t) => $t->unsignedBigInteger('planning_id')->nullable()->index()->after('ref_no'));
        }
    }

    public function down()
    {
        if (Schema::hasColumn('tb_wh_doc', 'planning_id')) {
            Schema::table('tb_wh_doc', fn (Blueprint $t) => $t->dropColumn('planning_id'));
        }
    }
};
