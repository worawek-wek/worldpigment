<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * tb_testmai_history — ประวัติการแก้ไขใบเทส (access_testmai) 15/12/2569
 *
 * เขียนจาก TestMaiController (store / destroy / importConfirm) เท่านั้น
 * `changes` = JSON {"คอลัมน์": [ค่าเดิม, ค่าใหม่]}
 */
class TestMaiHistory extends Model
{
    protected $table = 'tb_testmai_history';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['changes' => 'array'];

    // ใช้ป้าย/สีชุดเดียวกับประวัติกลุ่มราคา
    public const ACTIONS = ColorRateHistory::ACTIONS;
}
