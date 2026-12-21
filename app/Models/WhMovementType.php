<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * tb_wh_movement_type — ประเภทการเคลื่อนไหวสต๊อก (ระบบคลังสินค้า, 21/12/2569)
 * is_system = Y = ประเภทที่โค้ดอ้างด้วย code (RCV_PO / ISSUE_PROD / ...) ห้ามลบ/เปลี่ยนรหัส/เปลี่ยนทิศทาง/ปิดใช้งาน
 */
class WhMovementType extends Model
{
    protected $table = 'tb_wh_movement_type';

    protected $guarded = [];

    /** ทิศทาง — key ห้ามเปลี่ยน (เก็บลง direction) */
    public const DIRECTIONS = [
        'IN'   => 'รับเข้า (+)',
        'OUT'  => 'จ่ายออก (−)',
        'MOVE' => 'ย้าย (ยอดรวมไม่เปลี่ยน)',
    ];

    public const DIRECTION_BADGES = [
        'IN'   => 'bg-label-success',
        'OUT'  => 'bg-label-danger',
        'MOVE' => 'bg-label-info',
    ];
}
