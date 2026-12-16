<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanningSenddateLog extends Model
{
    // ประวัติการเปลี่ยนวันที่กำหนดทบทวน (senddate) + หมายเหตุ ของแต่ละ planning item (16/12/2569)
    protected $table = 'tb_planning_senddate_log';

    protected $guarded = [];

    protected $casts = [
        'changed_at' => 'datetime',
    ];
}
