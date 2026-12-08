<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Emp extends Authenticatable
{
    use HasFactory;

    protected $table = 'emp';

    // ตาราง emp ใช้ empno (varchar) เป็นคีย์หลัก ไม่ auto-increment และไม่มี created_at/updated_at
    protected $primaryKey = 'empno';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $guarded = [];

    // ชื่อ Role ที่ถือว่าเป็น "พนักงานหน้างาน" (Worker) — เก็บที่เดียวกันสะกดเพี้ยน (11/08/2569)
    public const WORKER_ROLE_NAME = 'Worker';

    // ชื่อ Role ที่ถือว่าเป็น "พนักงาน QC" — เข้าหน้าตรวจ QC (09/09/2569)
    public const QC_ROLE_NAME = 'QC';

    // Role ที่ดูหน้าวางแผนการผลิต (production-planning/planning) ได้อย่างเดียว
    // — ไม่มีปุ่ม "สร้างแผน" / "แก้ไข" และ server ตอบ 403 ถ้ายิงตรง (07/11/2569 ตามที่ผู้ใช้สั่ง)
    public const PLANNING_READONLY_ROLES = ['Sale', 'MK Admin'];

    // ชื่อ Role "ผู้ดูแลระบบ IT" — เข้าถึงได้ทุกเมนู + ผ่านทุกด่านสิทธิ์ เพิ่ม/แก้ไข/ลบ เหมือน admin (08/12/2569 ตามที่ผู้ใช้สั่ง)
    public const IT_ADMIN_ROLE_NAME = 'ITAdmin';

    // ไม่ส่งรหัสผ่าน (hash) ออกไปกับ response JSON
    protected $hidden = ['password', 'pwd'];

    // เป็นพนักงานหน้างาน (Worker) หรือไม่ — ดูจากชื่อ role
    public function isWorker(): bool
    {
        return $this->role_id
            && $this->role
            && $this->role->name === self::WORKER_ROLE_NAME;
    }

    // เป็นพนักงาน QC หรือไม่ — ดูจากชื่อ role
    public function isQc(): bool
    {
        return $this->role_id
            && $this->role
            && $this->role->name === self::QC_ROLE_NAME;
    }

    // เป็นผู้ดูแลระบบ IT (role ITAdmin) หรือไม่ — ดูจากชื่อ role
    public function isItAdmin(): bool
    {
        return $this->role_id
            && $this->role
            && $this->role->name === self::IT_ADMIN_ROLE_NAME;
    }

    // ดูหน้าวางแผนการผลิตได้อย่างเดียว (สร้าง/แก้ไขแผนไม่ได้) หรือไม่ — ดูจากชื่อ role
    public function isPlanningReadOnly(): bool
    {
        return $this->role_id
            && $this->role
            && in_array($this->role->name, self::PLANNING_READONLY_ROLES, true);
    }

    // ตาราง emp ไม่มีคอลัมน์ remember_token → ปิดการใช้ remember token
    public function getRememberTokenName()
    {
        return '';
    }

    // แผนกที่พนักงานสังกัด (เก็บเป็นชื่อแผนกใน emp.dept → อ้าง tb_departments.name)
    public function department()
    {
        return $this->belongsTo(Department::class, 'dept', 'name');
    }

    // สิทธิ์การใช้งาน (role) ของพนักงาน
    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }
}
