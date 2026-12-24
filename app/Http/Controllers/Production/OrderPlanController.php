<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;
use App\Models\PlanningHeader;
use App\Models\Department;
use App\Models\SemiPigment;

class OrderPlanController extends Controller
{
    public function index()
    {
        $departments = Department::where('is_active', 'Y')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        // ตัวเลือกกะการผลิตของฟอร์ม "ออกรายงาน PDF" — ชุดเดียวกับหน้าวางแผนการผลิต (16/12/2569)
        $work_shift_groups = \App\Models\WorkShift::activeNamesByGroup();
        $known = collect($work_shift_groups)->flatten();
        $work_shift_others = \App\Models\Planning::whereNotNull('work_shift')->where('work_shift', '<>', '')
            ->distinct()->orderBy('work_shift')->pluck('work_shift')
            ->reject(fn ($name) => $known->contains($name))->values();

        return view('production-planning.order-plan.index', [
            'departments'       => $departments,
            'work_shift_groups' => $work_shift_groups,
            'work_shift_others' => $work_shift_others,
        ]);
    }

    /**
     * ออกรายงาน PDF (16/12/2569 ตามที่ผู้ใช้สั่ง) — ผัง 17 คอลัมน์เดียวกับ /production-planning/planning/pdf
     * รับพารามิเตอร์ชุดเดียวกับหน้านั้น (search / company / planning_status / work_shift / end_job /
     * date_field / date_start / date_end / packing_date / packing_time_start / packing_time_end)
     * จากฟอร์มค้นหาของตัวเองใน modal — ไม่ใช่ตัวกรองของตาราง Order Plan
     *
     * ต่างจากหน้าวางแผนที่: เฉพาะรายการของ Order = header ระดับบนสุด (parent_planning_id ว่าง)
     * และ plan_type = ORDER ⇒ ไม่รวมแผน Semi (ทั้งที่แตกจากรายการ และที่สร้างเดี่ยว) และแผนภายใน PLAN
     */
    public function pdf(Request $request)
    {
        $plan = app(ProductionPlanController::class);

        return $plan->reportPdfResponse($plan->buildReportRows($this->reportQuery($plan)), $this->reportTitle($request), 'order-plan.pdf', $this->reportSubtitle($request));
    }

    /** ออก Excel ข้อมูลชุดเดียวกับ pdf() — ผังเดียวกับ /production-planning/planning/excel (16/12/2569) */
    public function excel(Request $request)
    {
        $plan = app(ProductionPlanController::class);

        return $plan->reportExcelResponse($plan->buildReportRows($this->reportQuery($plan)), $this->reportTitle($request), 'order-plan', $this->reportSubtitle($request));
    }

    /**
     * หัวรายงาน PDF/Excel (18/12/2569 ตามที่ผู้ใช้สั่ง)
     * กรอกวันที่บรรจุ = "รายงานบรรจุ วันที่ 17/ธันวาคม/2569" (ปี พ.ศ.) + ช่วงเวลาบรรจุถ้ากรอก
     * ไม่กรอกวันที่บรรจุ = หัวเดิม "รายงานวางแผนผลิต (Sale Order)"
     */
    private function reportTitle(Request $request): string
    {
        $raw = trim((string) $request->input('packing_date'));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return 'รายงานวางแผนผลิต (Sale Order)';
        }

        $title = 'รายงานบรรจุ วันที่ '.(int) $m[3].'/'.\App\Models\Holiday::MONTHS_FULL[(int) $m[2]].'/'.((int) $m[1] + 543);

        // (เวลาบรรจุมีผลเฉพาะตอนกรอกวันที่บรรจุ — ตรงกับ dataQuery())

        $from = trim((string) $request->input('packing_time_start'));
        $to   = trim((string) $request->input('packing_time_end'));
        if ($from !== '' || $to !== '') {
            $title .= ' เวลา '.($from !== '' ? $from : '00:00').' - '.($to !== '' ? $to : '23:59').' น.';
        }

        return $title;
    }

    /**
     * บรรทัดเงื่อนไขการค้นหาใต้หัวรายงาน PDF/Excel (18/12/2569 ตามที่ผู้ใช้สั่ง)
     * แสดงเฉพาะเงื่อนไขที่เลือกจริง คั่นด้วย " · " — วันที่/เวลาบรรจุอยู่ในหัวรายงานแล้วจึงไม่ซ้ำ
     * ตีความค่าเหมือน ProductionPlanController::dataQuery() (end_job ค่าเริ่มต้น N · date_field whitelist)
     */
    private function reportSubtitle(Request $request): string
    {
        $parts = [];

        $search = trim((string) $request->input('search'));
        if ($search !== '') {
            $parts[] = 'ค้นหา: "'.$search.'"';
        }

        $endJob = $request->input('end_job', 'N');
        $endJob = in_array($endJob, ['all', 'Y', 'N'], true) ? $endJob : 'N';
        $parts[] = 'สถานะปิดงาน: '.['all' => 'ทั้งหมด', 'Y' => 'ปิดงานแล้ว', 'N' => 'ยังไม่ปิดงาน'][$endJob];

        $company = trim((string) $request->input('company'));
        if ($company !== '') {
            $parts[] = 'แผนก: '.$company;
        }

        $status = trim((string) $request->input('planning_status'));
        if ($status !== '') {
            $parts[] = 'สถานะ: '.$status;
        }

        $shift = trim((string) $request->input('work_shift'));
        if ($shift === '__none') {
            $parts[] = 'กะ: ยังไม่ระบุกะ';
        } elseif (str_starts_with($shift, '__group:')) {
            $group = substr($shift, strlen('__group:'));
            $parts[] = 'กะ: '.(\App\Models\WorkShift::GROUPS[$group] ?? $group).' (ทั้งกลุ่ม)';
        } elseif ($shift !== '') {
            $parts[] = 'กะ: '.$shift;
        }

        $from = $this->thaiShortDate($request->input('date_start'));
        $to   = $this->thaiShortDate($request->input('date_end'));
        if ($from || $to) {
            $field = $request->input('date_field');
            $label = ['inplan' => 'Inplan', 'custwant' => 'Custwant', 'senddate' => 'SendDate'][$field] ?? 'Inplan';
            $range = $from && $to ? $from.' - '.$to : ($from ? 'ตั้งแต่ '.$from : 'ถึง '.$to);
            $parts[] = 'วันที่ '.$label.': '.$range;
        }

        return implode('  ·  ', $parts);
    }

    /** 'Y-m-d' → 'd/m/พ.ศ.' (ค่าผิดรูปแบบ = null — dataQuery() ก็ไม่กรอง) */
    private function thaiShortDate($value): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim((string) $value), $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $m[3].'/'.$m[2].'/'.((int) $m[1] + 543);
    }

    /** query รายการของรายงาน PDF/Excel — dataQuery() ของหน้าวางแผน + เฉพาะรายการของ Order */
    private function reportQuery(ProductionPlanController $plan)
    {
        return $plan->dataQuery()
            ->whereNotNull('tb_planning_header.id')
            ->whereNull('tb_planning_header.parent_planning_id')
            // เฉพาะ plan_type = ORDER (16/12/2569 ผู้ใช้ยืนยันครั้งสุดท้าย) — ไม่รวม PLAN และ SEMI/PIGMENT
            ->whereRaw("UPPER(COALESCE(tb_planning_header.plan_type, '')) = 'ORDER'");
    }

    public function datatable()
    {
        $data = $this->dataQuery();

        $response = DataTables::of($data)
            ->addIndexColumn()
            ->addColumn('item_count', function ($row) {
                return $row->plannings_count;
            })
            // Inplan = วันที่ inplan ล่าสุด (มากสุด) ในบรรดาแผน (planning) ของ Order นี้
            ->editColumn('custname', fn ($row) => $row->custname ?: '-')
            // Item No = รหัสสินค้า (itemno) ของรายการ (planning) ในออเดอร์ — ตัดซ้ำ/ว่างทิ้ง แล้วคั่นด้วย ", "
            ->addColumn('itemno_list', function ($row) {
                $items = collect($row->plannings)
                    ->pluck('itemno')
                    ->map(fn ($v) => trim((string) $v))
                    ->filter()
                    ->unique()
                    ->values();

                return $items->isEmpty() ? '-' : $items->implode(', ');
            })
            ->addColumn('inplan', fn ($row) => $row->plannings_max_inplan ? \Carbon\Carbon::parse($row->plannings_max_inplan)->format('d/m/Y') : '-')
            // สถานะ = รวมสถานะของทุกรายการ (plan + sub plan ทุกชั้น ยกเว้น Semi ที่เสร็จแล้ว) คั่นด้วย ","
            ->addColumn('status_list', function ($row) {
                $statuses = [];
                $this->collectStatuses($row->plannings, $statuses);
                $statuses = array_values(array_filter($statuses, fn ($s) => $s !== null && $s !== ''));
                $text = empty($statuses) ? '-' : implode(', ', array_map(fn ($s) => e($s), $statuses));

                // บรรทัดที่ 2: สถานะปิดงานของ Order (อ้างอิงคอลัมน์ end_order ของ tb_planning_header)
                $end_order_badge = ($row->end_order ?? 'N') === 'Y'
                    ? '<span class="badge bg-label-success">ปิดงาน</span>'
                    : '<span class="badge bg-label-warning">ยังไม่ปิดงาน</span>';

                return $text.'<br>'.$end_order_badge;
            })
            ->editColumn('custwant', fn ($row) => $row->custwant ? \Carbon\Carbon::parse($row->custwant)->format('d/m/Y') : '-')
            // น้ำหนัก PO (tb_planning_header.netqty) + น้ำหนักที่ผลิตได้รวม (16/12/2569 ตามที่ผู้ใช้สั่ง)
            // ผลิตได้รวม = SUM(weight_produced) ของรายการตรงของ Order (ไม่นับแผน semi/pigment) — เกณฑ์เดียวกับ
            // ProductionPlanController::weightProducedCheck() ที่ใช้ปิดออเดอร์อัตโนมัติ
            ->addColumn('netqty_display', fn ($row) => is_numeric($row->netqty) && (float) $row->netqty > 0
                ? number_format((float) $row->netqty, 2) : '-')
            ->addColumn('weight_produced_display', function ($row) {
                $produced = (float) ($row->weight_produced_total ?? 0);
                $net      = is_numeric($row->netqty) ? (float) $row->netqty : 0;
                if ($produced <= 0) {
                    return $net > 0 ? '<span class="text-danger">0.00</span>' : '-';
                }
                $text = number_format($produced, 2);
                if ($net <= 0) {
                    return $text; // ไม่มีน้ำหนัก PO ให้เทียบ
                }
                // ถึงน้ำหนัก PO แล้ว (เท่ากันพอดีก็นับ) = เขียว · ยังไม่ถึง = แดง
                $class = $produced >= $net ? 'text-success' : 'text-danger';

                return '<span class="'.$class.' fw-semibold">'.$text.'</span>';
            })
            ->addColumn('btnedit', function ($row) {
                return '<button class="btn btn-sm btn-icon btn-label-primary btn_view" data-planning_header_id="'.$row->id.'" title="ดูรายละเอียด">
                    <i class="ti ti-eye ti-sm"></i>
                </button>';
            })
            // mapping การเรียงลำดับสำหรับคอลัมน์ที่มาจาก subquery/aggregate
            ->orderColumn('inplan', $this->maxInplanSql() . ' $1')
            ->orderColumn('custname', $this->custnameSql() . ' $1')
            ->orderColumn('item_count', $this->itemCountSql() . ' $1')
            ->orderColumn('netqty_display', 'tb_planning_header.netqty $1')
            ->orderColumn('weight_produced_display', $this->weightProducedSql() . ' $1')
            // Item No / สถานะ (07/11/2569) — แถวที่ไม่มีค่าไปท้ายสุดเสมอ (ทั้ง asc/desc)
            ->orderColumn('itemno_list', '(' . $this->itemnoSortSql() . ' IS NULL), ' . $this->itemnoSortSql() . ' $1')
            ->orderColumn('status_list', '(' . $this->statusSortSql() . ' IS NULL), ' . $this->statusSortSql() . ' $1')
            // รายการ (ยังไม่จบงาน) ในต้นไม้ของ Order — ใช้ประกอบแถบเตือนขาด Semi/วัตถุดิบ ใน attachShortages()
            ->addColumn('shortage', fn ($row) => $this->openItems($row->plannings))
            ->rawColumns(['status_list', 'btnedit', 'shortage', 'weight_produced_display'])
            ->make(true);

        return $this->attachShortages($response);
    }

    /**
     * เงื่อนไข "รายการนี้ยังขาด Semi" — ชุดเดียวกับรายงานการขาดวัตถุดิบ (ReportController::buildMaterialShortageReport)
     * คำขอ semi (type=semi) ที่ยังรออนุมัติ/อนุมัติแล้ว และแผน semi ยังไม่จบงาน/ปิดออเดอร์
     */
    public static function semiShortageQuery()
    {
        return self::applySemiShortage(DB::table('tb_semi_pigment as s'));
    }

    /**
     * เติมเงื่อนไข "ยังขาด Semi" ให้ query ที่ from tb_semi_pigment as s (ใช้ร่วมกับตัวกรองหน้าวางแผนการผลิต)
     * แผน semi ที่ผลิตเสร็จแล้ว = จบงาน (end_job) หรือปิดออเดอร์ (end_order) ของ "แผน semi เอง" ผ่าน result_planning_id
     * — ห้ามใช้ s.planning_header_id เพราะเป็น header ของ Order หลัก (24/12/2569) · ยังไม่สร้างแผน = ยังขาด
     */
    public static function applySemiShortage($query)
    {
        return $query
            ->leftJoin('tb_planning as rp', 'rp.id', '=', 's.result_planning_id')
            ->leftJoin('tb_planning_header as rph', 'rph.id', '=', 'rp.planning_header_id')
            ->where('s.type', 'semi')
            ->whereIn('s.status', [SemiPigment::STATUS_REQUEST, SemiPigment::STATUS_APPROVED])
            ->whereRaw("IFNULL(rp.end_job, 'N') <> 'Y'")
            ->whereRaw("IFNULL(rph.end_order, 'N') <> 'Y'");
    }

    /**
     * รายการในต้นไม้ของ Order (รวม sub plan semi/pigment ทุกชั้น) ที่ยังไม่จบงาน (end_job != 'Y' รวม NULL)
     * ข้อมูลมาจาก relation ที่ eager-load ไว้แล้ว ไม่ยิง query เพิ่ม
     */
    private function openItems($plannings): array
    {
        $items = [];
        foreach ($plannings as $p) {
            // ยังไม่จบงาน และยังไม่มีวันที่ Inplan (มี Inplan แล้ว = ไม่ต้องเตือน — 21/12/2569 ตามที่ผู้ใช้สั่ง)
            if (($p->end_job ?? 'N') !== 'Y' && empty($p->inplan)) {
                $items[] = [
                    'id'     => $p->id,
                    'label'  => collect([trim((string) $p->red_bill_code), trim((string) $p->itemno)])->filter()->implode(' · '),
                    'remark' => trim((string) $p->shortage_remark),
                ];
            }
            foreach ($p->subHeadersRecursive as $header) {
                $items = array_merge($items, $this->openItems($header->planningsRecursive));
            }
        }

        return $items;
    }

    /**
     * แถบเตือน "ขาด Semi / ขาดวัตถุดิบ" ใต้แถวของ Order (10/12/2569 ตามที่ผู้ใช้สั่ง)
     * เปลี่ยนคอลัมน์ shortage จาก "รายการที่ยังไม่จบงาน" เป็น "บรรทัดที่ขาดจริง" —
     * ดึงคำขอ semi ของทุก Order ในหน้านั้นใน query เดียว (ไม่ยิงต่อแถว)
     * ขาดวัตถุดิบ = tb_planning.shortage_remark · ขาด Semi = itemno / semi_code / primary_color ของคำขอ (แบบรายงาน)
     */
    private function attachShortages($response)
    {
        $payload = $response->getData(true);
        $rows = $payload['data'] ?? [];

        $ids = collect($rows)->flatMap(fn ($r) => array_column($r['shortage'] ?? [], 'id'))->unique()->values();

        $semiByPlanning = $ids->isEmpty() ? collect() : $this->semiShortageQuery()
            ->whereIn('s.planning_id', $ids)
            ->orderBy('s.id')
            ->get(['s.planning_id', 's.itemno', 's.semi_code', 's.primary_color', 's.status'])
            ->groupBy('planning_id');

        foreach ($rows as $i => $row) {
            $lines = [];
            foreach ($row['shortage'] ?? [] as $item) {
                $semi = self::semiShortageText($semiByPlanning->get($item['id'], []));

                if ($item['remark'] !== '' || $semi !== '') {
                    $lines[] = ['label' => $item['label'], 'material' => $item['remark'], 'semi' => $semi];
                }
            }
            $rows[$i]['shortage'] = $lines;
        }

        $payload['data'] = $rows;

        return $response->setData($payload);
    }

    /**
     * ข้อความ "ขาด Semi" ของ 1 รายการ — 1 คำขอ = "itemno, semi_code, primary_color (สถานะ)" · หลายคำขอคั่นด้วย " / "
     * คำขอที่ข้อความซ้ำกันแสดงครั้งเดียว · สถานะ (10/12/2569 ตามที่ผู้ใช้สั่ง) ใช้ "อนุมัติแล้ว" ไม่ใช่ป้าย "อนุมัติ"
     * ของ SemiPigment::$statusLabels
     */
    public static function semiShortageText($requests): string
    {
        $statusText = [
            SemiPigment::STATUS_REQUEST  => 'รออนุมัติ',
            SemiPigment::STATUS_APPROVED => 'อนุมัติแล้ว',
        ];

        return collect($requests)
            ->map(function ($s) use ($statusText) {
                $code = collect([$s->itemno, $s->semi_code, $s->primary_color])
                    ->map(fn ($v) => trim((string) $v))
                    ->filter()
                    ->unique()
                    ->implode(', ');

                return trim(($code !== '' ? $code : 'Semi') . ' (' . ($statusText[$s->status] ?? $s->status) . ')');
            })
            ->unique()
            ->implode(' / ');
    }

    // ── subquery ที่ใช้ทั้งใน select / filter / order ──
    private function maxInplanSql(): string
    {
        return '(SELECT MAX(p.inplan) FROM tb_planning p WHERE p.planning_header_id = tb_planning_header.id)';
    }

    private function custnameSql(): string
    {
        // แปลง orderno (utf8mb4) เป็น charset/collation เดียวกับ morder.Orderno (utf8mb3_unicode_ci)
        // ไม่งั้น MySQL ไม่ใช้ PK ของ morder → สแกนทั้งตารางต่อแถว (เรียงคอลัมน์นี้ ~11-14 วิ, แก้ 10/12/2569)
        // เลขที่ใบเป็น ASCII ล้วน แปลงแล้วไม่มีตัวอักษรหาย
        return '(SELECT m.Custname FROM morder m'
            . ' WHERE m.Orderno = ' . \App\Support\LegacyCharset::sql('tb_planning_header.orderno') . ' LIMIT 1)';
    }

    /** น้ำหนักที่ผลิตได้รวม = SUM(weight_produced) ของรายการตรงของ Order (ไม่นับแผน semi/pigment) */
    private function weightProducedSql(): string
    {
        return '(SELECT COALESCE(SUM(p.weight_produced), 0) FROM tb_planning p WHERE p.planning_header_id = tb_planning_header.id)';
    }

    private function itemCountSql(): string
    {
        return '(SELECT COUNT(*) FROM tb_planning p WHERE p.planning_header_id = tb_planning_header.id)';
    }

    /**
     * คีย์ sort ของคอลัมน์ Item No = itemno ของรายการตรงของ Order เรียงตาม id
     * (ลำดับเดียวกับที่แสดง — ที่แสดงตัดตัวซ้ำ คีย์ sort ไม่ตัด) · ไม่มีรายการ = NULL
     */
    private function itemnoSortSql(): string
    {
        return "(SELECT GROUP_CONCAT(TRIM(p.itemno) ORDER BY p.id SEPARATOR ', ') FROM tb_planning p"
            . " WHERE p.planning_header_id = tb_planning_header.id AND TRIM(p.itemno) <> '')";
    }

    /**
     * คีย์ sort ของคอลัมน์สถานะ = planning_status ของรายการตรงของ Order เรียงตาม id
     * (ไม่นับสถานะใน sub plan semi/pigment — แต่สถานะตัวแรกตรงกับตัวแรกที่แสดงเสมอ)
     */
    private function statusSortSql(): string
    {
        return "(SELECT GROUP_CONCAT(TRIM(p.planning_status) ORDER BY p.id SEPARATOR ', ') FROM tb_planning p"
            . " WHERE p.planning_header_id = tb_planning_header.id AND TRIM(p.planning_status) <> '')";
    }

    /**
     * id ของ Order (header ระดับบนสุด) ที่มีพนักงานผู้รับผิดชอบ หรือ Item No. (tb_planning.itemno,
     * เพิ่ม 20/10/2569) ตรงกับคำค้น — ใช้ LEFT JOIN emp เพื่อให้รายการที่ไม่มีพนักงานยังค้น itemno ได้
     *
     * พนักงานถูกเก็บที่ tb_planning.empno (ระดับรายการ) ไม่ใช่ที่ header — และรายการอาจอยู่ใน
     * sub-header (semi/pigment) ลึกลงไปหลายชั้น จึงไล่ต้นไม้ด้วย recursive CTE
     * แล้วส่งกลับเป็น root_id เพื่อนำไปกรอง Order ในตารางหลัก
     */
    private function empSearchRootIds(string $search): array
    {
        $like = '%'.$search.'%';

        $sql = <<<'SQL'
WITH RECURSIVE tree AS (
    SELECT h.id AS root_id, h.id AS header_id, 0 AS depth
    FROM tb_planning_header h
    WHERE h.parent_planning_id IS NULL
    UNION ALL
    SELECT t.root_id, ch.id, t.depth + 1
    FROM tree t
    JOIN tb_planning p ON p.planning_header_id = t.header_id
    JOIN tb_planning_header ch ON ch.parent_planning_id = p.id
    WHERE t.depth < 20
)
SELECT DISTINCT t.root_id
FROM tree t
JOIN tb_planning p ON p.planning_header_id = t.header_id
LEFT JOIN emp e ON e.empno = p.empno
WHERE p.itemno LIKE ?
   OR p.empno LIKE ?
   OR e.empname LIKE ?
   OR e.empsur LIKE ?
   OR CONCAT(e.empname, ' ', e.empsur) LIKE ?
SQL;

        return array_map(
            fn ($r) => $r->root_id,
            DB::select($sql, [$like, $like, $like, $like, $like])
        );
    }

    public function dataQuery()
    {
        $search         = request('search');
        $saleno         = request('saleno');
        $company        = request('company');
        $inplanStart    = request('inplan_start');
        $inplanEnd      = request('inplan_end');
        $custwantStart  = request('custwant_start');
        $custwantEnd    = request('custwant_end');

        // สถานะปิดงาน (end_order): 'all' = ทั้งหมด (ไม่กรอง), 'Y' = ปิดงาน, 'N' = ยังไม่ปิดงาน
        // ค่าอื่น/ไม่ได้ส่งมา = ใช้ค่าเริ่มต้น 'N' (ยังไม่ปิดงาน)
        $endOrder = request('end_order', 'N');
        $endOrder = in_array($endOrder, ['all', 'Y', 'N'], true) ? $endOrder : 'N';

        $maxInplan = $this->maxInplanSql();

        // แผนการผลิตหลัก (Order) = header ที่ parent_planning_id ว่าง
        // ไม่ดึง header ที่ระบบสร้างภายใน (semi/pigment sub-headers ที่มี parent_planning_id)
        $data = PlanningHeader::query()
            ->whereNull('parent_planning_id')
            // หมายเหตุ: ต้อง select() ก่อน withCount/withMax ไม่งั้น select จะลบคอลัมน์ subquery ที่ withCount/withMax เพิ่มไว้
            ->select([
                'tb_planning_header.*',
                // ชื่อลูกค้า ดึงจากตาราง Order (morder) ตาม orderno
                DB::raw($this->custnameSql() . ' AS custname'),
                DB::raw($this->weightProducedSql() . ' AS weight_produced_total'),
            ])
            ->withCount('plannings')
            ->withMax('plannings', 'inplan')
            ->with('plannings.subHeadersRecursive')
            // ค้นหา: รหัส Order / รหัสลูกค้า / ชื่อลูกค้า (ชื่อลูกค้าอยู่ตาราง morder)
            //        / พนักงานผู้รับผิดชอบ + Item No. (อยู่ที่รายการในต้นไม้ของ Order นั้น)
            ->when(!empty($search), function ($query) use ($search) {
                $empRootIds = $this->empSearchRootIds($search);

                // ชื่อลูกค้า — ดึงเลขที่ใบจาก morder ก่อน แล้วกรองด้วยรายการค่า (10/12/2569)
                // เดิมเป็น EXISTS ผูกแถว: tb_planning_header.orderno (utf8mb4) กับ morder.Orderno (utf8mb3)
                // charset ต่างกัน MySQL จึงไม่ใช้ PK ของ morder → สแกน morder ทั้งตารางต่อทุก header
                // (~11 วินาที/ครั้ง × 2 ครั้งที่ Yajra นับ+ดึง) · IN (subquery) ใน OR ก็ช้าเท่ากัน
                $custOrdernos = DB::table('morder')
                    ->where('Custname', 'LIKE', '%'.$search.'%')
                    ->pluck('Orderno')
                    ->all();

                $query->where(function ($query) use ($search, $empRootIds, $custOrdernos) {
                    $query->where('tb_planning_header.orderno', 'LIKE', '%'.$search.'%')
                        ->orWhere('tb_planning_header.custno', 'LIKE', '%'.$search.'%')
                        ->orWhereIn('tb_planning_header.orderno', $custOrdernos)
                        ->orWhereIn('tb_planning_header.id', $empRootIds);
                });
            })
            // ค้นหาด้วยรหัส Sale (saleno ของ header) แบบ LIKE
            ->when(!empty($saleno), function ($query) use ($saleno) {
                $query->where('tb_planning_header.saleno', 'LIKE', '%'.$saleno.'%');
            })
            ->when(!empty($company), function ($query) use ($company) {
                $query->where('tb_planning_header.company', $company);
            })
            // กรองด้วยสถานะปิดงาน — 'ยังไม่ปิดงาน' นับรวมค่า NULL/ว่าง ด้วย
            ->when($endOrder === 'Y', function ($query) {
                $query->where('tb_planning_header.end_order', 'Y');
            })
            ->when($endOrder === 'N', function ($query) {
                $query->where(function ($query) {
                    $query->where('tb_planning_header.end_order', '!=', 'Y')
                        ->orWhereNull('tb_planning_header.end_order');
                });
            })
            // ค้นหาช่วงวันที่ Inplan (เทียบกับ inplan ล่าสุด/มากสุดของแผน)
            ->when(!empty($inplanStart), fn ($q) => $q->whereRaw("$maxInplan >= ?", [$inplanStart]))
            ->when(!empty($inplanEnd),   fn ($q) => $q->whereRaw("$maxInplan <= ?", [$inplanEnd]))
            // ค้นหาช่วงวันที่ Custwant
            ->when(!empty($custwantStart), fn ($q) => $q->whereDate('tb_planning_header.custwant', '>=', $custwantStart))
            ->when(!empty($custwantEnd),   fn ($q) => $q->whereDate('tb_planning_header.custwant', '<=', $custwantEnd))
            // เฉพาะ Order ที่มีรายการ (ยังไม่จบงาน) ขาด Semi / วัตถุดิบ (10/12/2569)
            ->when(request('shortage') === 'Y', fn ($q) => $q->whereIn('tb_planning_header.id', $this->shortageRootIds()));

        return $data;
    }

    /**
     * id ของ Order (header ระดับบนสุด) ที่มีรายการในต้นไม้ (รวม sub plan ทุกชั้น) ยังไม่จบงาน
     * และขาดวัตถุดิบ (shortage_remark ไม่ว่าง) หรือมีคำขอ semi ตาม semiShortageQuery() — เกณฑ์เดียวกับแถบเตือน
     */
    private function shortageRootIds(): array
    {
        $semiPlanningIds = $this->semiShortageQuery()->whereNotNull('s.planning_id')->pluck('s.planning_id')->all();

        $sql = <<<'SQL'
WITH RECURSIVE tree AS (
    SELECT h.id AS root_id, h.id AS header_id, 0 AS depth
    FROM tb_planning_header h
    WHERE h.parent_planning_id IS NULL
    UNION ALL
    SELECT t.root_id, ch.id, t.depth + 1
    FROM tree t
    JOIN tb_planning p ON p.planning_header_id = t.header_id
    JOIN tb_planning_header ch ON ch.parent_planning_id = p.id
    WHERE t.depth < 20
)
SELECT DISTINCT t.root_id, p.id AS planning_id, TRIM(IFNULL(p.shortage_remark, '')) <> '' AS has_remark
FROM tree t
JOIN tb_planning p ON p.planning_header_id = t.header_id
WHERE (p.end_job IS NULL OR p.end_job <> 'Y')
  AND p.inplan IS NULL
SQL;

        $semiSet = array_flip($semiPlanningIds);

        return collect(DB::select($sql))
            ->filter(fn ($r) => $r->has_remark || isset($semiSet[$r->planning_id]))
            ->pluck('root_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * รวบรวมสถานะ (planning_status) ของรายการ plan และ sub plan ทุกชั้นแบบ recursive
     * รายการของแผน Semi ที่จบงาน (end_job) หรือปิดออเดอร์ (end_order) แล้ว = ไม่แสดง (24/12/2569 ตามที่ผู้ใช้สั่ง)
     */
    private function collectStatuses($plannings, array &$statuses, ?PlanningHeader $subHeader = null): void
    {
        $isSemi     = $subHeader && strtoupper((string) $subHeader->plan_type) === 'SEMI';
        $semiClosed = $isSemi && $subHeader->end_order === 'Y';

        foreach ($plannings as $p) {
            if (!$semiClosed && !($isSemi && $p->end_job === 'Y')) {
                $statuses[] = $p->planning_status;
            }
            foreach ($p->subHeadersRecursive as $header) {
                $this->collectStatuses($header->planningsRecursive, $statuses, $header);
            }
        }
    }

    public function detail()
    {
        $planning_header_id = request('planning_header_id');

        $planning_header = PlanningHeader::with([
            'plannings.subHeadersRecursive',
        ])->find($planning_header_id);

        $html = view('production-planning.order-plan.detail', compact('planning_header'))->render();

        return response()->json([
            'status' => 200,
            'data'   => $html,
        ]);
    }
}
