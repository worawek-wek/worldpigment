<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * tb_pdprice_history — ประวัติการแก้ไขราคาทุน (pdprice) 15/12/2569
 *
 * เขียนจาก PdPriceController::store()/destroy() เท่านั้น
 * 1 แถว = 1 ครั้งที่ เพิ่ม / แก้ไข / ลบ (old_* = ค่าก่อน, new_* = ค่าหลัง)
 */
class PdPriceHistory extends Model
{
    protected $table = 'tb_pdprice_history';

    public $timestamps = false;

    protected $guarded = [];

    // ใช้ป้าย/สีชุดเดียวกับประวัติกลุ่มราคา
    public const ACTIONS = ColorRateHistory::ACTIONS;
}
