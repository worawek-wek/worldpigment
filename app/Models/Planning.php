<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\PlanningHeader;

class Planning extends Model
{
    use HasFactory;

    protected $table = 'tb_planning';

    protected $guarded = [];

    public function planning_header()
    {
        return $this->belongsTo(PlanningHeader::class, 'planning_header_id', 'id');
    }

    public function parent()
    {
        return $this->belongsTo(Planning::class, 'parent_planning_id', 'id');
    }

    // sub-order headers ที่ auto-สร้างจาก planning นี้
    public function semi_headers()
    {
        return $this->hasMany(PlanningHeader::class, 'parent_planning_id', 'id')
                    ->where('plan_type', 'semi');
    }

    public function pigment_headers()
    {
        return $this->hasMany(PlanningHeader::class, 'parent_planning_id', 'id')
                    ->where('plan_type', 'pigment');
    }

    // sub-order headers ทั้งหมด (semi + pigment) ที่ auto-สร้างจาก planning นี้
    public function sub_headers()
    {
        return $this->hasMany(PlanningHeader::class, 'parent_planning_id', 'id')
                    ->whereIn('plan_type', ['semi', 'pigment']);
    }

    // โหลด sub-headers แบบ recursive (ย่อยลงไปได้ไม่จำกัดชั้น)
    public function subHeadersRecursive()
    {
        return $this->sub_headers()->with('planningsRecursive');
    }

    // สถานะวิธีการผลิต (หลายแถวต่อ 1 planning item)
    public function prodMethods()
    {
        return $this->hasMany(PlanningProdMethod::class, 'planning_id')->orderBy('sort');
    }

    // การบรรจุ (หลายแถวต่อ 1 planning item) — เก็บใน tb_planning_packing
    public function packings()
    {
        return $this->hasMany(PlanningPacking::class, 'planning_id')->orderBy('sort');
    }

    // การเข้าคลัง (หลายแถวต่อ 1 planning item) — เก็บใน tb_planning_warehouse (29/10/2569)
    public function warehouses()
    {
        return $this->hasMany(PlanningWarehouse::class, 'planning_id')->orderBy('sort');
    }

    // ประวัติการเปลี่ยนวันที่กำหนดทบทวน (senddate) + หมายเหตุ — tb_planning_senddate_log (16/12/2569) เรียงเก่า → ใหม่
    public function senddateLogs()
    {
        return $this->hasMany(PlanningSenddateLog::class, 'planning_id')->orderBy('changed_at')->orderBy('id');
    }

    // สถานะ QC — คอลัมน์ qc_status เก็บเป็น id อ้างอิง master tb_qc_status (09/09/2569)
    public function qcStatus()
    {
        return $this->belongsTo(QcStatus::class, 'qc_status');
    }

}
