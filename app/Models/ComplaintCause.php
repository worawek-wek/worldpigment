<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * tb_complaint_cause — สรุปสาเหตุ (master ของช่องสรุปสาเหตุในฟอร์ม Complaint & NCR) (06/12/2569)
 * nc.CauseType เก็บ "ข้อความ" ที่ผู้ใช้เลือก/พิมพ์ ไม่ได้ผูก FK กับตารางนี้
 */
class ComplaintCause extends Model
{
    protected $table = 'tb_complaint_cause';

    protected $guarded = [];

    /** ตัวเลือกที่เปิดใช้งาน สำหรับรายการในฟอร์ม NC: [['code' => 'A', 'name' => '...'], ...] */
    public static function activeOptions(): array
    {
        return self::where('is_active', 'Y')
            ->orderBy('sort')->orderBy('code')
            ->get(['code', 'name'])
            ->map(fn ($r) => ['code' => (string) $r->code, 'name' => $r->name])
            ->all();
    }
}
