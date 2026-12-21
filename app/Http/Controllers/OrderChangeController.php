<?php

namespace App\Http\Controllers;

use App\Models\Emp;
use App\Models\OrderChange;
use App\Models\OrderChangeLine;
use App\Services\AccessControl;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * การเปลี่ยนแปลงคำสั่งซื้อ (20/10/2569) — แทนฟอร์ม Access "การเปลี่ยนแปลงคำสั่งซื้อ" ที่เก็บได้แค่ 3 ครั้ง
 *
 * suborder = สถานะปัจจุบัน (senddate = กำหนดส่งปัจจุบัน, Stock/Production = น้ำหนักปัจจุบัน)
 * tb_order_change + tb_order_change_line = ประวัติทุกครั้ง
 *
 * 3 การกระทำ (1 ครั้งที่กดบันทึก = 1 ใบเปลี่ยนแปลง):
 *   postpone  เลื่อนกำหนดส่งของรายการที่เลือก (เลือกได้หลายรายการพร้อมกัน)
 *   split     แยกน้ำหนักบางส่วนของ 1 รายการออกเป็นแถว suborder ใหม่ พร้อมกำหนดส่งของส่วนที่แยก
 *             (แถวใหม่มี parent_runno ชี้กลับแถวต้นทาง — แยกซ้อนได้ไม่จำกัดชั้น)
 *   weight    เปลี่ยนน้ำหนัก S / P ของ 1 รายการ (morder.netqty ปรับตามส่วนต่าง)
 *
 * บันทึกแล้วมีผลทันที — ยกเว้น "เลื่อนกำหนดส่ง" ที่ต้องขออนุมัติ (21/12/2569 ตามที่ผู้ใช้สั่ง):
 *   - รายการนั้นเลื่อนมาแล้ว 2 ครั้ง (ครั้งนี้เป็นครั้งที่ 3+) — นับรวมของระบบเดิม และแถวที่แยกออกมานับต่อจากต้นทาง
 *   - หรือกำหนดส่งใหม่เกิน 1 เดือน (ปฏิทิน) จากกำหนดส่งปัจจุบัน
 *   → ใบเป็น status = pending ยังไม่แตะ suborder.senddate จนกว่าผู้บริหารกดอนุมัติ (pending() / approve())
 *   ระหว่างรออนุมัติ รายการนั้นเลื่อน/แยกส่ง/เปลี่ยนน้ำหนักซ้ำไม่ได้ · ไม่อนุมัติ = ใบค้างเป็นประวัติ (rejected)
 * ⚠ suborder / morder เป็น MyISAM ⇒ ทรานแซกชันย้อนได้แค่ตาราง tb_order_change* (InnoDB)
 */
class OrderChangeController extends Controller
{
    /** prefix ของเลขที่ใบเมื่อใบสั่งไม่ได้ระบุแผนก */
    private const DEFAULT_PREFIX = 'OC';

    /**
     * Runno ของรายการที่มีประวัติการเปลี่ยนแปลงแล้ว (เป็นต้นทาง / เป็นแถวที่แยกออกมา)
     * — ฟอร์มใบสั่งซื้อห้ามแก้น้ำหนัก/กำหนดส่ง และห้ามลบรายการเหล่านี้ (ต้องทำผ่านฟอร์มนี้)
     */
    public static function lockedRunnos(string $orderno): array
    {
        $fromLines = DB::table('tb_order_change_line')->where('orderno', $orderno)
            ->get(['runno', 'split_runno']);

        $ids = [];
        foreach ($fromLines as $l) {
            $ids[] = (int) $l->runno;
            if ($l->split_runno) {
                $ids[] = (int) $l->split_runno;
            }
        }
        $children = DB::table('suborder')->where('Orderno', $orderno)->whereNotNull('parent_runno')->pluck('Runno');
        foreach ($children as $r) {
            $ids[] = (int) $r;
        }

        return array_values(array_unique($ids));
    }

    // ─────────────────────────────────────────────────────────────
    //  GET — ข้อมูลของใบสั่ง + รายการ + ประวัติ (เติมฟอร์ม)
    // ─────────────────────────────────────────────────────────────
    public function data(Request $request)
    {
        $orderno = trim((string) $request->query('orderno', ''));
        $order = $orderno === '' ? null : DB::table('morder')
            ->leftJoin('customer', 'customer.code', '=', 'morder.Custno')
            ->where('morder.Orderno', $orderno)
            ->first([
                'morder.Orderno', 'morder.Mdate', 'morder.Company', 'morder.PO', 'morder.Custno',
                'customer.name as custname', 'morder.DVpoint', 'morder.Emp', 'morder.supno',
                'morder.Send', 'morder.RP', 'morder.Spec', 'morder.Cer', 'morder.netqty',
            ]);

        if (!$order) {
            return response()->json(['found' => false]);
        }

        $counts = DB::table('tb_order_change_line')->where('orderno', $orderno)
            ->groupBy('runno')->selectRaw('runno, COUNT(*) as n')->pluck('n', 'runno');

        $postponeCount = $this->postponeCounter($orderno);
        $pendingRunnos = $this->pendingRunnos($orderno);

        $items = DB::table('suborder')->where('Orderno', $orderno)->orderBy('Runno')
            ->get(['Runno', 'Itemno', 'Lotno', 'Stock', 'Production', 'custwant', 'senddate',
                   'EndP', 'DVDate', 'Remark', 'parent_runno'])
            ->map(function ($r) use ($counts, $postponeCount, $pendingRunnos) {
                $r->change_count   = (int) ($counts[$r->Runno] ?? 0);
                $r->postpone_count = $postponeCount($r->Runno);   // เลื่อนที่มีผลแล้ว (ใช้ตัดสินการขออนุมัติ)
                $r->pending        = in_array((int) $r->Runno, $pendingRunnos, true);

                return $r;
            });

        $flag = fn ($v) => $v !== null && (int) $v !== 0;
        foreach (['Send', 'RP', 'Spec', 'Cer'] as $f) {
            $order->{$f} = $flag($order->{$f});
        }

        return response()->json([
            'found'   => true,
            'order'   => $order,
            'items'   => $this->sortAsTree($items),
            'history' => $this->history($orderno),
            'actions' => OrderChangeLine::ACTIONS,
            'statuses' => OrderChange::STATUSES,
            'rule'    => [
                'approval'   => OrderChange::hasApproval(),
                'free'       => OrderChange::FREE_POSTPONES,
                'max_months' => OrderChange::MAX_POSTPONE_MONTHS,
            ],
        ]);
    }

    /**
     * นับจำนวนครั้งที่รายการถูกเลื่อน (เฉพาะใบที่มีผลแล้ว) → closure(runno): int
     * แถวที่แยกออกมา = การเลื่อนของแถวต้นทางก่อนจุดแยก + การแยก (ถ้าวันส่งเปลี่ยน) + การเลื่อนของตัวเอง
     * (ตรรกะเดียวกับ OrderOutstandingController::dueHistory ที่รายงานใช้แสดง "เลื่อน 1-3")
     */
    private function postponeCounter(string $orderno): \Closure
    {
        $q = DB::table('tb_order_change_line as l')
            ->where('l.orderno', $orderno)
            ->whereIn('l.action', ['postpone', 'split'])
            ->orderBy('l.id');
        if (OrderChange::hasApproval()) {
            $q->join('tb_order_change as h', 'h.id', '=', 'l.change_id')
              ->where('h.status', OrderChange::STATUS_APPROVED);
        }
        $lines = $q->get(['l.id', 'l.runno', 'l.action', 'l.old_senddate', 'l.new_senddate', 'l.split_runno']);

        $postpones = $lines->where('action', 'postpone')->groupBy('runno');
        $splitOf   = $lines->where('action', 'split')->keyBy('split_runno');

        $count = function (int $runno, ?int $beforeId = null) use (&$count, $postpones, $splitOf) {
            $n = collect($postpones->get($runno, []))
                ->when($beforeId, fn ($c) => $c->filter(fn ($l) => $l->id < $beforeId))
                ->count();

            $split = $splitOf->get($runno);
            if ($split) {
                $n += $count((int) $split->runno, (int) $split->id);
                if ($this->ymd($split->old_senddate) !== $this->ymd($split->new_senddate)) {
                    $n++;
                }
            }

            return $n;
        };

        return fn ($runno) => $count((int) $runno);
    }

    /** Runno ที่อยู่ในใบเลื่อนที่ยังรออนุมัติ — ห้ามเปลี่ยนแปลงซ้ำจนกว่าจะอนุมัติ/ไม่อนุมัติ */
    private function pendingRunnos(string $orderno): array
    {
        if (!OrderChange::hasApproval()) {
            return [];
        }

        return DB::table('tb_order_change_line as l')
            ->join('tb_order_change as h', 'h.id', '=', 'l.change_id')
            ->where('l.orderno', $orderno)
            ->where('h.status', OrderChange::STATUS_PENDING)
            ->pluck('l.runno')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    /** เรียงแถวแบบต้นไม้ (แถวที่แยกออกมาอยู่ใต้แถวต้นทาง) + ใส่ depth ให้ฝั่งจอเยื้อง */
    private function sortAsTree($items): array
    {
        $byParent = [];
        $runnos = $items->pluck('Runno')->map(fn ($v) => (int) $v)->all();
        foreach ($items as $r) {
            // parent ที่ไม่อยู่ในใบนี้แล้ว (ถูกลบ) → ถือเป็นแถวบนสุด
            $p = ($r->parent_runno && in_array((int) $r->parent_runno, $runnos, true)) ? (int) $r->parent_runno : 0;
            $byParent[$p][] = $r;
        }

        $out = [];
        $walk = function ($parent, $depth) use (&$walk, &$out, $byParent) {
            foreach ($byParent[$parent] ?? [] as $r) {
                $r->depth = $depth;
                $out[] = $r;
                $walk((int) $r->Runno, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** ประวัติของใบสั่งนี้ — ใบใหม่→เก่า แต่ละใบพร้อมบรรทัด */
    private function history(string $orderno): array
    {
        $approvalCols = OrderChange::hasApproval()
            ? ['h.status', 'h.approval_reason', 'h.approved_by_name', 'h.approved_at', 'h.approve_remark']
            : [];

        $lines = DB::table('tb_order_change_line as l')
            ->join('tb_order_change as h', 'h.id', '=', 'l.change_id')
            ->leftJoin('suborder as s', function ($j) {
                $j->on('s.Runno', '=', 'l.runno')->on('s.Orderno', '=', 'l.orderno');
            })
            ->where('l.orderno', $orderno)
            // ใบจากเว็บเรียงตามลำดับที่บันทึกจริง (วันที่ใบกรอกย้อนหลังได้) · ใบระบบเดิมมีแต่วันที่ และเก่ากว่าใบเว็บเสมอ
            ->orderByRaw("h.source = 'web' DESC")
            ->orderByRaw("CASE WHEN h.source = 'web' THEN h.id END DESC")
            ->orderByRaw('COALESCE(h.change_date, h.created_at) DESC')
            ->orderByDesc('h.id')->orderBy('l.id')
            ->get(array_merge([
                'h.id as change_id', 'h.change_no', 'h.change_date', 'h.reason', 'h.source',
                'h.created_by_name', 'h.created_at',
                'l.runno', 'l.action', 'l.old_senddate', 'l.new_senddate',
                'l.old_stock', 'l.old_prod', 'l.new_stock', 'l.new_prod',
                'l.split_runno', 'l.split_stock', 'l.split_prod', 'l.remark',
                's.Itemno', 's.Lotno',
            ], $approvalCols));

        $docs = [];
        foreach ($lines as $l) {
            if (!isset($docs[$l->change_id])) {
                $docs[$l->change_id] = [
                    'change_no'   => $l->change_no,
                    'change_date' => $l->change_date,
                    'reason'      => $l->reason,
                    'source'      => $l->source,
                    'by'          => $l->created_by_name,
                    'created_at'  => $l->created_at,
                    'status'      => $l->status ?? OrderChange::STATUS_APPROVED,
                    'approval_reason' => $l->approval_reason ?? null,
                    'approved_by'     => $l->approved_by_name ?? null,
                    'approved_at'     => $l->approved_at ?? null,
                    'approve_remark'  => $l->approve_remark ?? null,
                    'lines'       => [],
                ];
            }
            $docs[$l->change_id]['lines'][] = $l;
        }

        return array_values($docs);
    }

    // ─────────────────────────────────────────────────────────────
    //  POST — บันทึกใบเปลี่ยนแปลง
    // ─────────────────────────────────────────────────────────────
    public function save(Request $request)
    {
        $orderno = trim((string) $request->input('orderno', ''));
        $action  = (string) $request->input('action', '');

        $order = $orderno === '' ? null : DB::table('morder')->where('Orderno', $orderno)->first(['Orderno', 'Company', 'netqty']);
        if (!$order) {
            return $this->fail('ไม่พบใบสั่งซื้อ ' . $orderno);
        }
        if (!isset(OrderChangeLine::ACTIONS[$action])) {
            return $this->fail('ไม่รู้จักการเปลี่ยนแปลงที่เลือก');
        }

        $changeDate = $this->parseDate($request->input('change_date')) ?? now()->toDateString();
        $reason     = trim((string) $request->input('reason', ''));

        $runnos = array_values(array_filter(array_map('intval', (array) $request->input('runnos', []))));
        if (!$runnos) {
            return $this->fail('กรุณาเลือกรายการ');
        }
        $rows = DB::table('suborder')->where('Orderno', $orderno)->whereIn('Runno', $runnos)->get()->keyBy('Runno');
        if ($rows->count() !== count(array_unique($runnos))) {
            return $this->fail('รายการที่เลือกไม่อยู่ในใบสั่งซื้อนี้ — กรุณาโหลดใบใหม่');
        }
        if ($action !== 'postpone' && count($runnos) !== 1) {
            return $this->fail('แยกส่ง / เปลี่ยนน้ำหนัก ทำได้ทีละ 1 รายการ');
        }
        $blocked = array_intersect($runnos, $this->pendingRunnos($orderno));
        if ($blocked) {
            $names = collect($blocked)->map(fn ($rn) => trim((string) $rows[$rn]->Itemno))->implode(', ');

            return $this->fail('รายการ ' . $names . ' มีใบเลื่อนกำหนดส่งที่รอผู้บริหารอนุมัติอยู่ — เปลี่ยนแปลงซ้ำได้หลังอนุมัติ/ไม่อนุมัติ');
        }
        $approvalWhy = [];

        // ── ตรวจค่าของแต่ละการกระทำ (ก่อนแตะ DB) ──
        if ($action === 'postpone') {
            $newDate = $this->parseDate($request->input('new_senddate'));
            if (!$newDate) {
                return $this->fail('กรุณาระบุกำหนดส่งใหม่');
            }
            $targets = $rows->filter(fn ($r) => $this->ymd($r->senddate) !== $newDate);
            if ($targets->isEmpty()) {
                return $this->fail('รายการที่เลือกมีกำหนดส่งเป็นวันนี้อยู่แล้ว');
            }
            if (OrderChange::hasApproval()) {
                $approvalWhy = $this->postponeApprovalReasons($orderno, $targets, $newDate);
            }
        } elseif ($action === 'split') {
            $src = $rows->first();
            $sS = $this->num($request->input('split_stock'));
            $sP = $this->num($request->input('split_prod'));
            $splitDate = $this->parseDate($request->input('split_senddate'));
            if ($sS < 0 || $sP < 0 || $sS + $sP <= 0) {
                return $this->fail('กรุณาระบุน้ำหนักที่จะแยก (S หรือ P) มากกว่า 0');
            }
            if ($sS > (float) $src->Stock + 1e-9 || $sP > (float) $src->Production + 1e-9) {
                return $this->fail('น้ำหนักที่แยกเกินน้ำหนักของรายการ (S ' . $this->fmt($src->Stock) . ' / P ' . $this->fmt($src->Production) . ')');
            }
            if (((float) $src->Stock - $sS) + ((float) $src->Production - $sP) <= 0) {
                return $this->fail('แยกทั้งหมดไม่ได้ — ถ้าจะเปลี่ยนวันส่งทั้งรายการ ให้ใช้ "เลื่อนกำหนดส่ง"');
            }
            if (!$splitDate) {
                return $this->fail('กรุณาระบุกำหนดส่งของส่วนที่แยก');
            }
        } else {
            $src = $rows->first();
            $nS = $this->num($request->input('new_stock'));
            $nP = $this->num($request->input('new_prod'));
            if ($nS < 0 || $nP < 0 || $nS + $nP <= 0) {
                return $this->fail('น้ำหนักใหม่ต้องมากกว่า 0');
            }
            if (abs($nS - (float) $src->Stock) < 1e-9 && abs($nP - (float) $src->Production) < 1e-9) {
                return $this->fail('น้ำหนักใหม่เท่ากับน้ำหนักเดิม');
            }
        }

        try {
            $pending = !empty($approvalWhy);
            $changeNo = DB::transaction(function () use ($request, $order, $orderno, $action, $changeDate, $reason, $rows, $approvalWhy, $pending) {
                $changeNo = $this->allocateChangeNo($order->Company);
                $account  = AccessControl::currentAccount();
                $now      = now();

                $changeId = DB::table('tb_order_change')->insertGetId([
                    'change_no'       => $changeNo,
                    'change_date'     => $changeDate,
                    'orderno'         => $orderno,
                    'reason'          => $reason !== '' ? $reason : null,
                    'source'          => 'web',
                ] + (OrderChange::hasApproval() ? [
                    'status'          => $pending ? OrderChange::STATUS_PENDING : OrderChange::STATUS_APPROVED,
                    'approval_reason' => $pending ? mb_substr($this->reasonText($approvalWhy, $rows)->implode(' / '), 0, 255) : null,
                ] : []) + [
                    'created_by_type'=> $account ? ($account instanceof Emp ? 'emp' : 'user') : null,
                    'created_by'      => $account ? (string) $account->getKey() : null,
                    'created_by_name' => $account ? $this->accountName($account) : null,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ]);

                $line = fn (array $d) => DB::table('tb_order_change_line')->insert($d + [
                    'change_id' => $changeId, 'orderno' => $orderno, 'action' => $action,
                    'created_at' => $now, 'updated_at' => $now,
                ]);

                if ($action === 'postpone') {
                    $newDate = $this->parseDate($request->input('new_senddate'));
                    foreach ($rows as $r) {
                        if ($this->ymd($r->senddate) === $newDate) {
                            continue;
                        }
                        $line([
                            'runno'        => $r->Runno,
                            'old_senddate' => $this->ymd($r->senddate),
                            'new_senddate' => $newDate,
                            'remark'       => isset($approvalWhy[$r->Runno]) ? implode(' · ', $approvalWhy[$r->Runno]) : null,
                        ]);
                        // รออนุมัติ = ยังไม่เปลี่ยนกำหนดส่ง (approve() เขียนให้ตอนอนุมัติ)
                        if (!$pending) {
                            DB::table('suborder')->where('Orderno', $orderno)->where('Runno', $r->Runno)
                                ->update(['senddate' => $newDate . ' 00:00:00']);
                        }
                    }
                } elseif ($action === 'split') {
                    $src = $rows->first();
                    $sS = $this->num($request->input('split_stock'));
                    $sP = $this->num($request->input('split_prod'));
                    $splitDate = $this->parseDate($request->input('split_senddate'));
                    $keepS = round((float) $src->Stock - $sS, 6);
                    $keepP = round((float) $src->Production - $sP, 6);

                    // แถวใหม่ = สำเนาข้อมูลสินค้าของแถวต้นทาง (ไม่คัดลอกวันผลิตเสร็จ/วันส่งจริง/เลขที่ใบส่ง)
                    $newRunno = DB::table('suborder')->insertGetId([
                        'Orderno'      => $orderno,
                        'Itemno'       => $src->Itemno,
                        'Lotno'        => $src->Lotno,
                        'nold'         => $src->nold,
                        'prodname'     => $src->prodname,
                        'custwant'     => $src->custwant,
                        'Remark'       => $src->Remark,
                        'Stock'        => $sS,
                        'Production'   => $sP,
                        'senddate'     => $splitDate . ' 00:00:00',
                        'parent_runno' => $src->Runno,
                    ]);
                    DB::table('suborder')->where('Orderno', $orderno)->where('Runno', $src->Runno)
                        ->update(['Stock' => $keepS, 'Production' => $keepP]);

                    $line([
                        'runno'        => $src->Runno,
                        'old_senddate' => $this->ymd($src->senddate),
                        'new_senddate' => $splitDate,
                        'old_stock'    => (float) $src->Stock,
                        'old_prod'     => (float) $src->Production,
                        'new_stock'    => $keepS,
                        'new_prod'     => $keepP,
                        'split_runno'  => $newRunno,
                        'split_stock'  => $sS,
                        'split_prod'   => $sP,
                    ]);
                } else {
                    $src = $rows->first();
                    $nS = $this->num($request->input('new_stock'));
                    $nP = $this->num($request->input('new_prod'));
                    DB::table('suborder')->where('Orderno', $orderno)->where('Runno', $src->Runno)
                        ->update(['Stock' => $nS, 'Production' => $nP]);
                    $line([
                        'runno'     => $src->Runno,
                        'old_stock' => (float) $src->Stock,
                        'old_prod'  => (float) $src->Production,
                        'new_stock' => $nS,
                        'new_prod'  => $nP,
                    ]);

                    // น้ำหนักรวมของใบ (ใช้หากลุ่มราคา) ปรับตามส่วนต่าง — ใบที่ไม่ได้กรอกน้ำหนักรวมไว้ ไม่แตะ
                    if ($order->netqty !== null) {
                        $delta = ($nS + $nP) - ((float) $src->Stock + (float) $src->Production);
                        DB::table('morder')->where('Orderno', $orderno)
                            ->update(['netqty' => round((float) $order->netqty + $delta, 6)]);
                    }
                }

                return $changeNo;
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'บันทึกไม่สำเร็จ: ' . $e->getMessage()], 500);
        }

        if ($pending) {
            return response()->json([
                'success'   => true,
                'pending'   => true,
                'change_no' => $changeNo,
                'reasons'   => $this->reasonText($approvalWhy, $rows)->values(),
                'message'   => 'บันทึกใบเลื่อนกำหนดส่งเลขที่ ' . $changeNo . ' แล้ว — รอผู้บริหารอนุมัติ กำหนดส่งยังไม่เปลี่ยนจนกว่าจะอนุมัติ',
            ]);
        }

        return response()->json([
            'success'   => true,
            'change_no' => $changeNo,
            'message'   => 'บันทึกใบเปลี่ยนแปลงเลขที่ ' . $changeNo . ' เรียบร้อย',
        ]);
    }

    /**
     * เหตุที่การเลื่อนต้องขออนุมัติ → [Runno => ['เลื่อนครั้งที่ 3 ...', 'เลื่อนเกิน 1 เดือน ...']] (ไม่ต้องขอ = ไม่มี key)
     */
    private function postponeApprovalReasons(string $orderno, $targets, string $newDate): array
    {
        $count = $this->postponeCounter($orderno);
        $out = [];
        foreach ($targets as $r) {
            $why = [];
            $nth = $count($r->Runno) + 1;
            if ($nth > OrderChange::FREE_POSTPONES) {
                $why[] = 'เลื่อนครั้งที่ ' . $nth . ' (เกิน ' . OrderChange::FREE_POSTPONES . ' ครั้ง)';
            }
            $cur = $this->ymd($r->senddate);
            if ($cur) {
                $limit = Carbon::parse($cur)->addMonthsNoOverflow(OrderChange::MAX_POSTPONE_MONTHS);
                if ($newDate > $limit->format('Y-m-d')) {
                    $why[] = 'เลื่อนเกิน ' . OrderChange::MAX_POSTPONE_MONTHS . ' เดือน (เลื่อนได้ถึง ' . $limit->format('d/m/Y') . ')';
                }
            }
            if ($why) {
                $out[$r->Runno] = $why;
            }
        }

        return $out;
    }

    /** [Runno => [เหตุ...]] → ["Itemno: เหตุ · เหตุ", ...] */
    private function reasonText(array $why, $rows)
    {
        return collect($why)->map(fn ($w, $rn) => trim((string) ($rows[$rn]->Itemno ?? $rn)) . ': ' . implode(' · ', $w));
    }

    // ─────────────────────────────────────────────────────────────
    //  อนุมัติการเลื่อนกำหนดส่ง (21/12/2569) — ปุ่ม "อนุมัติการเลื่อน" แถวบนของหน้า /order
    // ─────────────────────────────────────────────────────────────

    /** GET — ใบเลื่อนที่รออนุมัติทั้งหมด (เก่า→ใหม่) พร้อมบรรทัด */
    public function pending()
    {
        if (!OrderChange::hasApproval()) {
            return response()->json(['count' => 0, 'docs' => [], 'not_ready' => true]);
        }

        $heads = DB::table('tb_order_change as h')
            ->leftJoin('morder as m', 'm.Orderno', '=', \App\Support\LegacyCharset::col('h.orderno'))
            ->leftJoin('customer as c', 'c.code', '=', 'm.Custno')
            ->where('h.status', OrderChange::STATUS_PENDING)
            ->orderBy('h.id')
            ->get(['h.id', 'h.change_no', 'h.change_date', 'h.orderno', 'h.reason', 'h.approval_reason',
                   'h.created_by_name', 'h.created_at', 'm.Company', 'm.Custno',
                   DB::raw('COALESCE(c.name, m.Custname) as custname')]);

        $lines = $heads->isEmpty() ? collect() : DB::table('tb_order_change_line as l')
            ->leftJoin('suborder as s', function ($j) {
                $j->on('s.Runno', '=', 'l.runno')->on('s.Orderno', '=', \App\Support\LegacyCharset::col('l.orderno'));
            })
            ->whereIn('l.change_id', $heads->pluck('id'))
            ->orderBy('l.id')
            ->get(['l.change_id', 'l.runno', 'l.old_senddate', 'l.new_senddate', 'l.remark',
                   's.Itemno', 's.Lotno', 's.Stock', 's.Production', 's.senddate as cur_senddate'])
            ->groupBy('change_id');

        $docs = $heads->map(function ($h) use ($lines) {
            $h->lines = array_values(($lines[$h->id] ?? collect())->all());

            return $h;
        });

        return response()->json(['count' => $docs->count(), 'docs' => $docs->values()]);
    }

    /** POST — อนุมัติ / ไม่อนุมัติ ใบเลื่อน 1 ใบ (กรอกรหัสพนักงาน · ไม่อนุมัติต้องมีเหตุผล) */
    public function approve(Request $request)
    {
        if (!OrderChange::hasApproval()) {
            return $this->fail('ระบบอนุมัติการเลื่อนยังไม่พร้อม — ยังไม่ได้รัน migration');
        }

        $id       = (int) $request->input('change_id');
        $decision = (string) $request->input('decision');
        $empno    = trim((string) $request->input('empno', ''));
        $remark   = trim((string) $request->input('remark', ''));

        if (!in_array($decision, ['approve', 'reject'], true)) {
            return $this->fail('ไม่รู้จักคำสั่ง');
        }
        if ($empno === '') {
            return response()->json(['success' => false, 'bad_empno' => true, 'message' => 'กรุณากรอกรหัสพนักงาน'], 422);
        }
        $emp = DB::table('emp')->where('empno', $empno)->where('is_active', 'Y')->first(['empno', 'empname', 'empsur']);
        if (!$emp) {
            return response()->json(['success' => false, 'bad_empno' => true, 'message' => 'รหัสพนักงานไม่ถูกต้อง'], 422);
        }
        if ($decision === 'reject' && $remark === '') {
            return $this->fail('กรุณาระบุเหตุผลที่ไม่อนุมัติ');
        }

        try {
            $result = DB::transaction(function () use ($id, $decision, $emp, $remark) {
                // tb_order_change เป็น InnoDB ⇒ lockForUpdate กันสองคนกดพร้อมกันได้จริง
                $h = DB::table('tb_order_change')->where('id', $id)->lockForUpdate()->first();
                if (!$h) {
                    return 'ไม่พบใบเปลี่ยนแปลง';
                }
                if ($h->status !== OrderChange::STATUS_PENDING) {
                    return 'ใบ ' . $h->change_no . ' ถูกดำเนินการไปแล้ว (' . (OrderChange::STATUSES[$h->status]['label'] ?? $h->status) . ')';
                }

                if ($decision === 'approve') {
                    $lines = DB::table('tb_order_change_line')->where('change_id', $id)->where('action', 'postpone')->get();
                    foreach ($lines as $l) {
                        if ($l->new_senddate) {
                            DB::table('suborder')->where('Orderno', $l->orderno)->where('Runno', $l->runno)
                                ->update(['senddate' => $this->ymd($l->new_senddate) . ' 00:00:00']);
                        }
                    }
                }

                $name = trim(($emp->empname ?? '') . ' ' . ($emp->empsur ?? ''));
                DB::table('tb_order_change')->where('id', $id)->update([
                    'status'           => $decision === 'approve' ? OrderChange::STATUS_APPROVED : OrderChange::STATUS_REJECTED,
                    'approved_by'      => $emp->empno,
                    'approved_by_name' => mb_substr($name !== '' ? $name : $emp->empno, 0, 100),
                    'approved_at'      => now(),
                    'approve_remark'   => $remark !== '' ? mb_substr($remark, 0, 255) : null,
                    'updated_at'       => now(),
                ]);

                return $h;
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['success' => false, 'message' => 'บันทึกไม่สำเร็จ: ' . $e->getMessage()], 500);
        }

        if (is_string($result)) {
            return $this->fail($result);
        }

        return response()->json([
            'success' => true,
            'message' => ($decision === 'approve' ? 'อนุมัติ' : 'ไม่อนุมัติ') . 'ใบเลื่อนเลขที่ ' . $result->change_no . ' เรียบร้อย',
        ]);
    }

    /**
     * จองเลขที่ใบเปลี่ยนแปลง = <prefix แผนก><เลข 6 หลัก> เช่น CP000122 (ต่อจากเลขเดิมของระบบ Access)
     * tb_order_change_run เป็น InnoDB ⇒ lockForUpdate กันสองคนกดพร้อมกันได้จริง — ต้องเรียกใน transaction
     */
    private function allocateChangeNo(?string $company): string
    {
        $prefix = strtoupper(trim((string) $company));
        if (!preg_match('/^[A-Z]{1,4}$/', $prefix)) {
            $prefix = self::DEFAULT_PREFIX;
        }

        DB::table('tb_order_change_run')->insertOrIgnore(['prefix' => $prefix, 'last_no' => 0]);
        $next = (int) DB::table('tb_order_change_run')->where('prefix', $prefix)->lockForUpdate()->value('last_no');

        do {
            $next++;
            $no = $prefix . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
        } while (DB::table('tb_order_change')->where('change_no', $no)->exists());

        DB::table('tb_order_change_run')->where('prefix', $prefix)->update(['last_no' => $next]);

        return $no;
    }

    private function accountName($account): string
    {
        if ($account instanceof Emp) {
            $name = trim(($account->empname ?? '') . ' ' . ($account->empsur ?? ''));

            return $name !== '' ? $name : (string) $account->empno;
        }

        return trim((string) ($account->name ?: $account->username));
    }

    private function fail(string $message)
    {
        return response()->json(['success' => false, 'message' => $message], 422);
    }

    /** d/m/Y หรือ Y-m-d → Y-m-d (ผิดรูปแบบ / วันที่ไม่มีจริง = null) */
    private function parseDate($value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $value, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    private function ymd($value): ?string
    {
        return $value ? Carbon::parse($value)->format('Y-m-d') : null;
    }

    private function num($value): float
    {
        $value = str_replace(',', '', trim((string) $value));

        return is_numeric($value) ? (float) $value : 0.0;
    }

    private function fmt($value): string
    {
        return number_format((float) $value, 2);
    }
}
