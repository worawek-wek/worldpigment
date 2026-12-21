<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** tb_wh_unit — หน่วยนับ (ระบบคลังสินค้า, 21/12/2569) · is_system = Y (KG / BAG) ห้ามลบ/เปลี่ยนรหัส */
class WhUnit extends Model
{
    protected $table = 'tb_wh_unit';

    protected $guarded = [];
}
