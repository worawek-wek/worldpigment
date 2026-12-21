<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** tb_wh_warehouse — คลังสินค้า (ระบบคลังสินค้า, 21/12/2569) */
class WhWarehouse extends Model
{
    protected $table = 'tb_wh_warehouse';

    protected $guarded = [];

    /** ประเภทคลัง — key ห้ามเปลี่ยน (เก็บลง wh_type) */
    public const TYPES = [
        'RM' => 'วัตถุดิบ',
        'FG' => 'สินค้าสำเร็จรูป',
        'PK' => 'บรรจุภัณฑ์',
        'OT' => 'อื่น ๆ',
    ];

    public function locations()
    {
        return $this->hasMany(WhLocation::class, 'warehouse_id');
    }

    /** ตัวเลือกคลังที่เปิดใช้งาน (id => "code - name") */
    public static function activeOptions()
    {
        return static::where('is_active', 'Y')->orderBy('sort')->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn ($w) => [$w->id => $w->code . ' - ' . $w->name]);
    }
}
