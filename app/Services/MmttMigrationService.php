<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ย้ายงานค้างจากแผนการผลิตเดิม (ตาราง mmtt) เข้า tb_planning_header + tb_planning (07/12/2569)
 * ใช้ร่วมกันโดย artisan `planning:import-mmtt` และเมนู "ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก" (/system-migration)
 *
 * กลุ่มงาน:
 *   order    = Orderno มีใน morder → plan_type ORDER (header 1 ใบต่อ Orderno)
 *   internal = มีรหัสสินค้าแต่ไม่มีใน morder (CX/TC/TR/PV/CP …) → plan_type PLAN
 *   other    = ล้างเครื่อง / ทดลอง / จอดเครื่อง (MB/VM/TW/SL/RB) → PLAN
 *
 * STU_Now → planning_status เทียบชื่อกับ tb_planning_status ของแผนก (ไม่พบ = ปล่อยว่าง — ผู้ใช้สั่ง)
 * Remark3 (วิธีล้าง) → tb_planning_prod_method เทียบชื่อกับ tb_prod_method (ไม่พบ = ข้าม)
 * header ที่ย้ายมาได้ remark = HEADER_MARK → ใช้ระบุชุด / ย้อนกลับ
 * รันซ้ำได้: ข้ามแถวที่ header (orderno + plan_type) หรือ red_bill_code มีอยู่แล้ว
 */
class MmttMigrationService
{
    public const HEADER_MARK = 'ย้ายจากแผนผลิตเดิม (mmtt)';

    public const GROUPS = [
        'order' => 'งานตามใบสั่งซื้อ (มีใน morder)',
        'internal' => 'งานภายใน / Semi (ไม่มีใน morder)',
        'other' => 'ล้างเครื่อง / ทดลอง / จอดเครื่อง (MB VM TW SL RB)',
    ];

    public const ACTION_MOVE = 'ย้าย';

    /** prefix ของงานที่ไม่ใช่การผลิตสินค้า */
    private const OTHER_PREFIXES = ['MB', 'VM', 'TW', 'SL', 'RB'];

    /** แผนกที่ tb_planning_header.company รับได้ (enum) */
    private const HEADER_COMPANIES = ['CP', 'MB', 'DB', 'SPP'];

    /** ตารางลูกของ tb_planning ที่ลบตามตอนย้อนกลับ */
    private const CHILD_TABLES = ['tb_planning_prod_method', 'tb_planning_packing', 'tb_planning_warehouse', 'tb_planning_status_log'];

    private array $prodMethods = [];

    // ─── สรุปสถานะปัจจุบัน ─────────────────────────────────────────

    public function stats(): array
    {
        $headerIds = $this->markedHeaderIds();
        $planningIds = DB::table('tb_planning')->whereIn('planning_header_id', $headerIds)->pluck('id');

        return [
            'db' => DB::connection()->getDatabaseName() . ' @ ' . config('database.connections.mysql.host'),
            'mmtt' => DB::table('mmtt')->count(),
            'statuses' => DB::table('tb_planning_status')->where('is_active', 'Y')->count(),
            'prod_methods' => DB::table('tb_prod_method')->where('is_active', 'Y')->count(),
            'headers' => $headerIds->count(),
            'plannings' => $planningIds->count(),
            'prod_method_rows' => DB::table('tb_planning_prod_method')->whereIn('planning_id', $planningIds)->count(),
            'all_headers' => DB::table('tb_planning_header')->count(),
            'all_plannings' => DB::table('tb_planning')->count(),
        ];
    }

    // ─── ย้ายงาน ──────────────────────────────────────────────────

    /** ตรวจ (ไม่เขียน DB) → ['report' => แถวสำหรับแสดง/CSV, 'plans' => [[header, planning, pmId], ...]] */
    public function analyze(array $groups): array
    {
        $this->loadProdMethods();

        $rows = DB::table('mmtt')->orderBy('Company')->orderBy('Orderno')->get();
        $orders = DB::table('morder')->whereIn('Orderno', $rows->pluck('Orderno')->unique())
            ->get(['Orderno', 'Mdate', 'Company', 'Custno', 'supno', 'netqty'])->keyBy('Orderno');

        $statuses = [];
        foreach (DB::table('tb_planning_status as s')
            ->leftJoin('tb_departments as d', 'd.id', '=', 's.dept')
            ->where('s.is_active', 'Y')->get(['d.name as dept', 's.name']) as $s) {
            $statuses[trim((string) $s->dept)][trim((string) $s->name)] = $s->name;
        }
        $qcStatuses = DB::table('tb_qc_status')->pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [trim($n) => $id]);
        $existingHeaders = DB::table('tb_planning_header')->get(['orderno', 'plan_type'])
            ->map(fn ($h) => $h->plan_type . '|' . $h->orderno)->flip();
        $existingRedBills = DB::table('tb_planning')->whereNotNull('red_bill_code')->pluck('red_bill_code')->flip();

        $plans = [];
        $report = [];
        $seenRedBills = [];
        foreach ($rows as $r) {
            $orderno = trim((string) $r->Orderno);
            $order = $orders[$orderno] ?? null;
            $group = $this->groupOf($orderno, $order);
            $notes = [];

            $stu = trim((string) $r->STU_Now);
            $dept = trim((string) $r->Company);
            $status = null;
            if ($stu !== '') {
                $status = $statuses[$dept][$stu] ?? null;
                if (!$status) $notes[] = "สถานะ '$stu' ไม่มีใน planning-status ของ $dept (ปล่อยว่าง)";
            }

            $qc = null;
            $qcName = trim((string) $r->QC_NEW);
            if ($qcName !== '') {
                $qc = $qcStatuses[$qcName] ?? null;
                if (!$qc) $notes[] = "ผล QC '$qcName' ไม่มีใน tb_qc_status";
            }

            $headerCompany = in_array($dept, self::HEADER_COMPANIES, true) ? $dept : null;
            if (!$headerCompany) $notes[] = "แผนก '$dept' ไม่อยู่ใน CP/MB/DB/SPP (header ไม่มีแผนก)";

            $redBill = trim((string) $r->Note1) ?: $orderno;
            $planType = $group === 'order' ? 'ORDER' : 'PLAN';

            $header = [
                'planning_code' => mb_substr($orderno, 0, 50),
                'mdate' => $this->dt($order->Mdate ?? $r->Mdate),
                'company' => $headerCompany,
                'orderno' => mb_substr($orderno, 0, 50),
                'custno' => $order->Custno ?? ($r->Custno ?: null),
                'saleno' => $order->supno ?? ($r->SALENO ?: null),
                'netqty' => $order->netqty ?? null,
                'custwant' => $this->d($r->custwant),
                'senddate' => $this->d($r->senddate),
                'remark' => self::HEADER_MARK,
                'plan_type' => $planType,
                'end_order' => 'N',
            ];

            $weight = $r->Production !== null && (float) $r->Production != 0 ? $r->Production : $r->Stock;
            $planning = [
                'plan_type' => $planType,
                'end_job' => 'N',
                'red_bill_code' => $redBill,
                'company' => $dept ?: null,
                'itemno' => $r->Itemno ?: null,
                'lot' => $r->LOT ?: null,
                'quantity' => $order->netqty ?? $weight,
                'weight' => $weight,
                'machine_no' => $r->MAC_NO ?: null,
                'planning_status' => $status,
                'mdate' => $this->d($order->Mdate ?? $r->Mdate),
                'custwant' => $this->d($r->custwant),
                'senddate' => $this->d($r->senddate),
                'inplan' => $this->d($r->INPLAN),
                'start_date' => $this->d($r->PRO_Start_Date) ?: $this->d($r->PRO_Start_Time),
                'start_time' => $this->t($r->PRO_Start_Time),
                'qc_date' => $this->d($r->QC_Date),
                'qc_time' => $this->t($r->QC_Time),
                'qc_status' => $qc,
                'semi' => $r->SEMI ?: null,
                'pigment' => $r->PIGMENT ?: null,
                'remark' => $r->Remark ?: null,
                'planning_remark' => $r->Remark4 ?: null,
            ];

            $action = self::ACTION_MOVE;
            if (!in_array($group, $groups, true)) {
                $action = 'ข้าม (กลุ่มไม่ได้เลือก)';
            } elseif (isset($existingHeaders[$planType . '|' . $header['orderno']])) {
                $action = 'ข้าม (มี header แล้ว)';
            } elseif (isset($existingRedBills[$redBill]) || isset($seenRedBills[$redBill])) {
                $action = 'ข้าม (เลขที่ใบเบิกซ้ำ)';
            }

            [$pmId, $pmNote] = $this->resolveProdMethod($r->Remark3, $dept);
            if ($pmNote) $notes[] = $pmNote;

            if ($action === self::ACTION_MOVE) {
                $seenRedBills[$redBill] = true;
                $plans[] = [$header, $planning, $pmId];
            }

            // ข้อมูลที่ยังไม่รู้ที่ลง — จดไว้ให้ตรวจ
            foreach (['En_DATE', 'QTY_NET', 'QC2Date'] as $col) {
                if ($r->$col !== null && trim((string) $r->$col) !== '' && (string) $r->$col !== '0') {
                    $notes[] = "$col=" . $r->$col . ' (ยังไม่ย้าย)';
                }
            }

            $report[] = [
                'group' => $group, 'action' => $action, 'company' => $dept, 'orderno' => $orderno,
                'red_bill_code' => $redBill, 'itemno' => $r->Itemno, 'lot' => $r->LOT, 'weight' => $weight,
                'machine_no' => $r->MAC_NO, 'inplan' => $planning['inplan'], 'stu_now' => $stu,
                'planning_status' => $status, 'prod_method' => trim((string) $r->Remark3),
                'prod_method_id' => $pmId, 'notes' => implode(' | ', $notes),
            ];
        }

        return ['report' => $report, 'plans' => $plans];
    }

    /** ย้ายจริง (ทรานแซกชันเดียว) → ['report', 'plannings' => จำนวน, 'headers' => จำนวน] */
    public function migrate(array $groups): array
    {
        $result = $this->analyze($groups);

        $headerIds = [];
        DB::transaction(function () use ($result, &$headerIds) {
            foreach ($result['plans'] as [$header, $planning, $pmId]) {
                $key = $header['plan_type'] . '|' . $header['orderno'];
                if (!isset($headerIds[$key])) {
                    $headerIds[$key] = DB::table('tb_planning_header')->insertGetId($header + ['created_at' => now(), 'updated_at' => now()]);
                }
                $planningId = DB::table('tb_planning')->insertGetId($planning + [
                    'planning_header_id' => $headerIds[$key], 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($pmId) $this->insertProdMethod($planningId, $pmId);
            }
        });

        return ['report' => $result['report'], 'plannings' => count($result['plans']), 'headers' => count($headerIds)];
    }

    // ─── วิธีล้าง (Remark3) ให้งานที่ย้ายไปแล้ว ────────────────────────

    /** เติมวิธีล้างให้งานที่ย้ายจาก mmtt แล้วแต่ยังไม่มีวิธีล้าง → ['report', 'added'] */
    public function prodMethods(bool $execute): array
    {
        $this->loadProdMethods();
        $plannings = DB::table('tb_planning as p')
            ->join('tb_planning_header as h', 'h.id', '=', 'p.planning_header_id')
            ->where('h.remark', self::HEADER_MARK)
            ->get(['p.id', 'p.red_bill_code'])->keyBy('red_bill_code');
        $hasPm = DB::table('tb_planning_prod_method')->whereIn('planning_id', $plannings->pluck('id'))
            ->pluck('planning_id')->flip();

        $todo = [];
        $report = [];
        foreach (DB::table('mmtt')->whereRaw("TRIM(IFNULL(Remark3,'')) <> ''")->orderBy('Orderno')->get() as $r) {
            $redBill = trim((string) $r->Note1) ?: trim((string) $r->Orderno);
            $dept = trim((string) $r->Company);
            [$pmId, $note] = $this->resolveProdMethod($r->Remark3, $dept);
            $p = $plannings[$redBill] ?? null;

            if (!$p) $action = 'ข้าม (ไม่ได้ย้ายงานนี้มา)';
            elseif (isset($hasPm[$p->id])) $action = 'ข้าม (มีวิธีล้างแล้ว)';
            elseif (!$pmId) $action = 'ข้าม (ไม่พบวิธีล้างใน master)';
            else {
                $action = self::ACTION_MOVE;
                $todo[$p->id] = $pmId; // red_bill ซ้ำใน mmtt = ใช้แถวแรก (ตรงกับที่ย้ายงานไว้)
                $hasPm[$p->id] = true;
            }
            $report[] = ['action' => $action, 'company' => $dept, 'red_bill_code' => $redBill,
                'prod_method' => trim((string) $r->Remark3), 'prod_method_id' => $pmId, 'notes' => (string) $note];
        }

        if ($execute) {
            DB::transaction(function () use ($todo) {
                foreach ($todo as $planningId => $pmId) $this->insertProdMethod($planningId, $pmId);
            });
        }

        return ['report' => $report, 'added' => count($todo)];
    }

    // ─── ย้อนกลับ ─────────────────────────────────────────────────

    /**
     * ลบงานที่ย้ายจาก mmtt ทั้งชุด (header ที่มี HEADER_MARK + tb_planning + ตารางลูก)
     * บล็อกถ้ามีคำขอ semi/pigment หรือแผนลูกผูกกับงานชุดนี้ (ต้องลบเองก่อน)
     * → ['ok' => bool, 'message', 'counts' => [ตาราง => จำนวน]]
     */
    public function rollback(bool $execute): array
    {
        $headerIds = $this->markedHeaderIds();
        $planningIds = DB::table('tb_planning')->whereIn('planning_header_id', $headerIds)->pluck('id');

        $counts = ['tb_planning_header' => $headerIds->count(), 'tb_planning' => $planningIds->count()];
        foreach (self::CHILD_TABLES as $t) {
            $counts[$t] = DB::table($t)->whereIn('planning_id', $planningIds)->count();
        }

        $blockers = [
            'คำขอ Semi/Pigment' => DB::table('tb_semi_pigment')->whereIn('planning_id', $planningIds)->count(),
            'แผนลูก (semi/pigment header)' => DB::table('tb_planning_header')->whereIn('parent_planning_id', $planningIds)->count(),
        ];
        $blocked = array_filter($blockers);
        if ($blocked) {
            $list = implode(', ', array_map(fn ($n, $k) => "$k $n รายการ", $blocked, array_keys($blocked)));
            return ['ok' => false, 'message' => "ย้อนกลับไม่ได้: มี $list ผูกกับงานชุดนี้ — ต้องลบก่อน", 'counts' => $counts];
        }

        if ($execute && $headerIds->isNotEmpty()) {
            DB::transaction(function () use ($headerIds, $planningIds) {
                foreach (self::CHILD_TABLES as $t) {
                    DB::table($t)->whereIn('planning_id', $planningIds)->delete();
                }
                DB::table('tb_planning')->whereIn('id', $planningIds)->delete();
                DB::table('tb_planning_header')->whereIn('id', $headerIds)->delete();
            });
        }

        return ['ok' => true, 'message' => $execute ? 'ย้อนกลับแล้ว' : 'ตรวจแล้ว ย้อนกลับได้', 'counts' => $counts];
    }

    // ─── CSV ──────────────────────────────────────────────────────

    /** เขียน CSV ลง storage/app/mmtt-import (มี BOM ให้ Excel อ่านไทยได้) → ชื่อไฟล์ */
    public function writeCsv(array $report, string $name): string
    {
        $dir = self::csvDir();
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $file = $name . '-' . now()->format('Ymd-His') . '.csv';
        $fh = fopen($dir . '/' . $file, 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_keys($report[0] ?? ['empty' => '']));
        foreach ($report as $row) fputcsv($fh, $row);
        fclose($fh);

        return $file;
    }

    public static function csvDir(): string
    {
        return storage_path('app/mmtt-import');
    }

    // ─── helpers ──────────────────────────────────────────────────

    private function markedHeaderIds()
    {
        return DB::table('tb_planning_header')->where('remark', self::HEADER_MARK)->pluck('id');
    }

    private function loadProdMethods(): void
    {
        $this->prodMethods = [];
        foreach (DB::table('tb_prod_method')->where('is_active', 'Y')->orderBy('id')->get(['id', 'name', 'dept']) as $m) {
            $k = $this->pmKey($m->name);
            $this->prodMethods[trim((string) $m->dept)][$k] ??= $m->id;
            $this->prodMethods[''][$k] ??= $m->id;
        }
    }

    // เทียบชื่อวิธีล้างแบบไม่สนช่องว่าง/ตัวพิมพ์ ("ABS ( E )" = "ABS (E)", "PP, PP" = "PP,PP")
    private function pmKey($name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', (string) $name));
    }

    /** @return array{0: int|null, 1: string|null} [prod_method_id, หมายเหตุ] */
    private function resolveProdMethod($remark3, string $dept): array
    {
        $text = trim((string) $remark3);
        if ($text === '') return [null, null];
        $k = $this->pmKey($text);
        $id = $this->prodMethods[$dept][$k] ?? $this->prodMethods[''][$k] ?? null;

        return $id ? [$id, null] : [null, "วิธีล้าง '$text' ไม่มีใน master (ข้าม)"];
    }

    private function insertProdMethod(int $planningId, int $pmId): void
    {
        DB::table('tb_planning_prod_method')->insert([
            'planning_id' => $planningId, 'prod_method_id' => $pmId, 'sort' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function groupOf(string $orderno, $order): string
    {
        if ($order) return 'order';
        if (in_array(strtoupper(substr($orderno, 0, 2)), self::OTHER_PREFIXES, true)) return 'other';
        return 'internal';
    }

    private function d($v): ?string
    {
        if (empty($v) || str_starts_with((string) $v, '0000')) return null;
        $c = Carbon::parse($v);
        return $c->year < 1900 ? null : $c->format('Y-m-d');
    }

    private function dt($v): ?string
    {
        if (empty($v) || str_starts_with((string) $v, '0000')) return null;
        return Carbon::parse($v)->format('Y-m-d H:i:s');
    }

    // เวลาแบบ Access (1899-12-30 HH:MM:SS) หรือ datetime ปกติ → H:i:s
    private function t($v): ?string
    {
        if (empty($v)) return null;
        return Carbon::parse($v)->format('H:i:s');
    }
}
