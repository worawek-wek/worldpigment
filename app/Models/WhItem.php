<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** tb_wh_item — ทะเบียนสินค้า / วัตถุดิบ (ระบบคลังสินค้า, 22/12/2569) */
class WhItem extends Model
{
    protected $table = 'tb_wh_item';

    protected $guarded = [];

    /** ประเภทสินค้า — key ห้ามเปลี่ยน (เก็บลง item_type) */
    public const TYPES = [
        'RM' => 'วัตถุดิบ',
        'SF' => 'กึ่งสำเร็จรูป (Semi)',
        'FG' => 'สินค้าสำเร็จรูป',
        'PK' => 'บรรจุภัณฑ์',
        'OT' => 'อื่น ๆ',
    ];

    public const TYPE_BADGES = [
        'RM' => 'bg-label-info',
        'SF' => 'bg-label-warning',
        'FG' => 'bg-label-success',
        'PK' => 'bg-label-primary',
        'OT' => 'bg-label-secondary',
    ];

    public function unit()
    {
        return $this->belongsTo(WhUnit::class, 'unit_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(WhWarehouse::class, 'warehouse_id');
    }
}
