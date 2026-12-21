<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * หัวใบเปลี่ยนแปลงคำสั่งซื้อ (20/10/2569) — 1 ใบมีได้หลายบรรทัด (tb_order_change_line)
 * source: web = บันทึกจากระบบนี้ · legacy = ย้ายมาจาก suborder.Cdate1-3 / Oldweight ของระบบ Access
 *
 * status (21/12/2569): approved = มีผลแล้ว · pending = รอผู้บริหารอนุมัติการเลื่อน · rejected = ไม่อนุมัติ
 */
class OrderChange extends Model
{
    protected $table = 'tb_order_change';

    protected $guarded = [];

    public const STATUS_APPROVED = 'approved';
    public const STATUS_PENDING  = 'pending';
    public const STATUS_REJECTED = 'rejected';

    /** ป้ายไทย + สี badge */
    public const STATUSES = [
        'approved' => ['label' => 'มีผลแล้ว',     'badge' => 'bg-label-success'],
        'pending'  => ['label' => 'รออนุมัติ',     'badge' => 'bg-warning text-dark'],
        'rejected' => ['label' => 'ไม่อนุมัติ',    'badge' => 'bg-label-danger'],
    ];

    /** เลื่อนได้ไม่เกินกี่ครั้งก่อนต้องขออนุมัติ */
    public const FREE_POSTPONES = 2;

    /** เลื่อนแต่ละครั้งได้ไม่เกินกี่เดือนจากกำหนดส่งปัจจุบัน (เดือนปฏิทิน) */
    public const MAX_POSTPONE_MONTHS = 1;

    private static ?bool $hasApproval = null;

    /** รัน migration 2026_12_21_110000 แล้วหรือยัง — ยังไม่รัน = ทำงานแบบเดิม (ไม่มีขั้นอนุมัติ) */
    public static function hasApproval(): bool
    {
        return self::$hasApproval ??= Schema::hasColumn('tb_order_change', 'status');
    }

    public function lines()
    {
        return $this->hasMany(OrderChangeLine::class, 'change_id')->orderBy('id');
    }
}
