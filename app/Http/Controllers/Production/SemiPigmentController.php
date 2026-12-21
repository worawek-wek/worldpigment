<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;
use App\Models\SemiPigment;
use App\Models\Pigment;
use App\Models\Planning;
use App\Models\PlanningHeader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls as WriterXls;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class SemiPigmentController extends Controller
{
    /* ===================== หน้า: รออนุมัติ ===================== */

    public function index()
    {
        return view('production-planning.semi-pigment.index', [
            'companies' => $this->companyOptions(),
        ]);
    }

    /**
     * รายชื่อแผนก (company) ที่มีอยู่จริงในรายการ Semi — ไม่ซ้ำ ตัดค่าว่าง เรียงแบบธรรมชาติ
     * ใช้เป็นตัวเลือกใน dropdown กรองแผนกของหน้ารายการ (แทนการ hardcode)
     */
    private function companyOptions(): array
    {
        $codes = SemiPigment::query()
            ->where('type', 'semi')
            ->whereNotNull('company')
            ->where('company', '!=', '')
            ->distinct()
            ->pluck('company')
            ->all();

        natcasesort($codes);

        return array_values($codes);
    }

    /**
     * Query ของรายการ Semi ตามเงื่อนไขค้นหาปัจจุบัน (ข้อความ / สถานะ / ช่วงวันที่)
     * ใช้ร่วมกันระหว่าง datatable และ export excel เพื่อให้ได้ชุดข้อมูลเดียวกันเสมอ
     */
    private function semiListQuery()
    {
        // หน้านี้แสดงเฉพาะ Semi แล้ว (Pigment แยกไปหน้า production.pigment.index)
        // กรองตามสถานะที่เลือก (รออนุมัติ / อนุมัติแล้ว / ไม่อนุมัติ) — ค่าว่าง = ทุกสถานะ
        $status = request('status');

        return $this->baseQuery()
            ->where('type', 'semi')
            ->when(!empty($status), fn ($q) => $q->where('status', $status));
    }

    public function datatable()
    {
        // eager-load planning เพื่อดึง "เลขที่ใบเบิก Red Bill (งาน)" ของแผนที่ Semi นี้ผูกอยู่ (กัน N+1)
        $data = $this->semiListQuery()->with('planning');

        return DataTables::of($data)
            // # ใช้ DT_RowIndex จาก addIndexColumn() — เรียงตามลำดับที่แสดงจริง (รองรับ sort + pagination)
            ->addIndexColumn()
            ->addColumn('type_badge', fn ($row) => $this->typeBadge($row))
            ->addColumn('status_badge', fn ($row) => $this->statusBadge($row))
            // เลขที่ใบเบิก Red Bill ของ "งานผลิต" (tb_planning) ที่ผูกกับ Semi นี้ — ค่าเดียวกับคอลัมน์ (งาน) ใน PDF/Excel
            // มาจาก relation — search ไม่ได้ (searchable=false) แต่ sort ได้ผ่าน orderColumn ด้านล่าง
            ->addColumn('job_red_bill', fn ($row) => optional($row->planning)->red_bill_code ?: '-')
            // รหัสสินค้า Item No. ของ "งานผลิต" เดียวกัน — คนละตัวกับ itemno ของ Semi เอง (07/10/2569)
            ->addColumn('job_itemno', fn ($row) => optional($row->planning)->itemno ?: '-')
            // sort 2 คอลัมน์ข้างบนด้วย subquery จาก tb_planning (21/12/2569 ตามที่ผู้ใช้สั่ง)
            // ISNULL(...) นำหน้า = รายการที่ไม่มีงานผูก/ค่าว่าง ไปท้ายสุดทั้ง asc/desc
            ->orderColumn('job_red_bill', $this->jobSortSql('red_bill_code'))
            ->orderColumn('job_itemno', $this->jobSortSql('itemno'))
            // คอลัมน์ที่มีค่าว่างได้ — ค่าว่างไปท้ายสุดทั้ง asc/desc (21/12/2569 ตามที่ผู้ใช้สั่ง)
            ->orderColumn('weight_request', 'ISNULL(tb_semi_pigment.weight_request), tb_semi_pigment.weight_request $1')
            ->orderColumn('weight_production', 'ISNULL(tb_semi_pigment.weight_production), tb_semi_pigment.weight_production $1')
            ->orderColumn('order_date', 'ISNULL(tb_semi_pigment.order_date), tb_semi_pigment.order_date $1')
            ->orderColumn('want_date', 'ISNULL(tb_semi_pigment.want_date), tb_semi_pigment.want_date $1')
            ->orderColumn('company', "ISNULL(NULLIF(tb_semi_pigment.company, '')), tb_semi_pigment.company \$1")
            ->orderColumn('custno', "ISNULL(NULLIF(tb_semi_pigment.custno, '')), tb_semi_pigment.custno \$1")
            // สถานะ = ลำดับเดียวกับป้าย: รออนุมัติ → อนุมัติ ยังไม่สร้างแผน → อนุมัติ สร้างแล้ว → ไม่อนุมัติ
            ->orderColumn('status', "CASE tb_semi_pigment.status WHEN 'request' THEN 1 WHEN 'approved' THEN IF(tb_semi_pigment.result_planning_id IS NULL, 2, 3) ELSE 4 END \$1")
            ->editColumn('order_date', fn ($row) => $row->order_date ? \Carbon\Carbon::parse($row->order_date)->format('d/m/Y') : '-')
            // วันที่ขอ = วันที่สร้างรายการ (created_at)
            ->editColumn('created_at', fn ($row) => $row->created_at ? \Carbon\Carbon::parse($row->created_at)->format('d/m/Y') : '-')
            ->editColumn('want_date', fn ($row) => $row->want_date ? \Carbon\Carbon::parse($row->want_date)->format('d/m/Y') : '-')
            ->addColumn('action', fn ($row) => $this->actionButtons($row))
            ->rawColumns(['type_badge', 'status_badge', 'action'])
            ->make(true);
    }

    /* ===================== Export Excel ===================== */

    /**
     * Export รายการ Semi เป็นไฟล์ Excel — "ใบขอสั่งทำ SEMI"
     *
     * ใช้ query ชุดเดียวกับ datatable (semiListQuery) จึงได้ข้อมูลตามเงื่อนไขค้นหาที่เลือกอยู่
     * และดึงมาทุกแถว (ไม่แบ่งหน้า) — ต่างจาก datatable ที่ Yajra ตัดตามหน้าที่แสดง
     */
    public function exportExcel()
    {
        // export เรียงใหม่→เก่าตาม id เสมอ (baseQuery ไม่ได้ orderBy แล้ว จึงระบุที่นี่)
        // eager-load planning เพื่อดึงเลขที่ใบเบิก (Red Bill) + รหัสสินค้า (Item No.) ของ "งานผลิต" ที่ Semi นี้ผูกอยู่ (กัน N+1)
        $rows = $this->semiListQuery()->with('planning')->orderBy('tb_semi_pigment.id', 'desc')->get();

        // หัวคอลัมน์ + ชื่อฟิลด์ที่ใช้ดึงค่า (เรียงตามลำดับคอลัมน์ในไฟล์)
        $headers = [
            'วันที่ขอ',
            'Semi No.',
            'วันที่สั่ง',
            'วันที่ต้องการ',
            'แผนกที่ผลิต',
            'ใช้กับ',
            'แม่สี',
            'ยอดคงเหลือ',
            'Lot No.',
            'ยอดใช้ย้อนหลัง 2 เดือน',
            'แผนกที่ใช้',
            'น้ำหนักที่ใช้',
            'ผลิตเพิ่ม',
            'น้ำหนักที่จะผลิต',
            'เลขที่ออกใบแดง',
            'ผลการอนุมัติ',
            'หมายเหตุ',
            // 2 คอลัมน์ท้าย: ค่าจาก "งานผลิต" (tb_planning) ที่ Semi นี้ผูกอยู่ — คนละตัวกับของ Semi เอง
            'เลขที่ใบเบิก Red Bill (งาน)',
            'รหัสสินค้า Item No. (งาน)',
        ];

        // ตำแหน่งคอลัมน์ที่ต้องจัดรูปแบบเป็นตัวเลขทศนิยม 2 ตำแหน่ง
        $numericColumns = ['H', 'J', 'L', 'M', 'N'];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('ใบขอสั่งทำ SEMI');

        $lastCol = 'S'; // 19 คอลัมน์ = A..S (หมายเหตุ = Q, คอลัมน์งานผลิต = R,S)

        // แถวที่ 1: หัวเรื่อง
        $sheet->setCellValue('A1', 'ใบขอสั่งทำ SEMI');
        $sheet->mergeCells('A1:'.$lastCol.'1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // แถวที่ 2: เงื่อนไขที่ใช้ค้นหา + วันเวลาที่ export (ให้ตรวจสอบย้อนหลังได้ว่าไฟล์มาจากเงื่อนไขไหน)
        $sheet->setCellValue('A2', $this->exportConditionText().' | พิมพ์เมื่อ '.now()->format('d/m/Y H:i'));
        $sheet->mergeCells('A2:'.$lastCol.'2');
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setARGB('FF666666');

        // แถวที่ 3: หัวตาราง
        $headerRow = 3;
        $sheet->fromArray($headers, null, 'A'.$headerRow);
        $sheet->getStyle('A'.$headerRow.':'.$lastCol.$headerRow)->getFont()->setBold(true);
        $sheet->getStyle('A'.$headerRow.':'.$lastCol.$headerRow)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFD9E1F2');
        $sheet->getStyle('A'.$headerRow.':'.$lastCol.$headerRow)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);

        // 2 คอลัมน์ท้าย (R,S = ค่าจาก "งานผลิต") เน้นพื้นสีเหลืองให้ต่างจากคอลัมน์อื่น (ตรงกับ PDF)
        $sheet->getStyle('R'.$headerRow.':S'.$headerRow)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFFFE699');

        // แถวข้อมูล
        $rowIndex = $headerRow + 1;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $this->excelDate($row->created_at),
                $row->semi_code,
                $this->excelDate($row->order_date),
                $this->excelDate($row->want_date),
                $row->company,
                $row->itemno,
                $row->primary_color,
                $row->balance,
                $row->lot_no,
                $row->retrospective,
                $row->custno,
                $row->weight_request,
                $row->increase_production,
                $row->weight_production,
                $row->red_bill_code,
                $row->statusLabel(),
                $row->remark,
                // งานผลิตที่ผูกอยู่ (อาจว่างถ้าเป็น Semi แบบสร้างเองไม่ผูกแผน)
                optional($row->planning)->red_bill_code,
                optional($row->planning)->itemno,
            ], null, 'A'.$rowIndex);

            $rowIndex++;
        }

        $lastRow = $rowIndex - 1;

        // ตีเส้นตาราง + จัดรูปแบบ เฉพาะเมื่อมีข้อมูลอย่างน้อย 1 แถว
        if ($lastRow >= $headerRow + 1) {
            $dataRange = 'A'.$headerRow.':'.$lastCol.$lastRow;

            $sheet->getStyle($dataRange)->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN);

            // วันที่ + ผลการอนุมัติ จัดกึ่งกลาง
            foreach (['A', 'C', 'D', 'P'] as $col) {
                $sheet->getStyle($col.($headerRow + 1).':'.$col.$lastRow)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }

            // คอลัมน์ตัวเลข แสดงทศนิยม 2 ตำแหน่ง ชิดขวา
            foreach ($numericColumns as $col) {
                $range = $col.($headerRow + 1).':'.$col.$lastRow;
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }

            // 2 คอลัมน์ท้าย (R,S = ค่าจาก "งานผลิต") พื้นสีเหลืองอ่อนในแถวข้อมูล (ตรงกับ PDF)
            $sheet->getStyle('R'.($headerRow + 1).':S'.$lastRow)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFFFF2CC');
        } else {
            $sheet->getStyle('A'.$headerRow.':'.$lastCol.$headerRow)->getBorders()->getAllBorders()
                ->setBorderStyle(Border::BORDER_THIN);
        }

        // ปรับความกว้างคอลัมน์อัตโนมัติ
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet->freezePane('A'.($headerRow + 1));

        $fileName = 'ใบขอสั่งทำ_SEMI_'.now()->format('Ymd_His').'.xls';

        // ส่งไฟล์ให้ดาวน์โหลดตรงๆ ไม่เขียนลงดิสก์ (ไม่ทิ้งไฟล์ค้างใน public/)
        return response()->streamDownload(function () use ($spreadsheet) {
            (new WriterXls($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type'  => 'application/vnd.ms-excel',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /* ===================== Export PDF ===================== */

    /**
     * Export รายการ Semi เป็นไฟล์ PDF — "ใบขอสั่งทำ SEMI"
     *
     * ใช้ query + ชุดคอลัมน์เดียวกับ exportExcel (semiListQuery) เพื่อให้ PDF ตรงกับไฟล์ Excel
     * ทุกประการ (18 คอลัมน์ตามฟอร์ม) — ดึงทุกแถวตามเงื่อนไขค้นหาปัจจุบัน (ไม่แบ่งหน้า)
     */
    public function exportPdf()
    {
        $rows = $this->semiListQuery()->with('planning')->orderBy('tb_semi_pigment.id', 'desc')->get();

        $html = view('production-planning.semi-pigment.pdf', [
            'rows'    => $rows,
            'summary' => $this->exportConditionText().' | พิมพ์เมื่อ '.now()->format('d/m/Y H:i'),
        ])->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4-L', // แนวนอน (คอลัมน์เยอะตามฟอร์ม)
            'margin_left'   => 6,
            'margin_right'  => 6,
            'margin_top'    => 8,
            'margin_bottom' => 8,
        ]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont   = true;
        $mpdf->SetFont('sarabun');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="semi-request.pdf"',
        ]);
    }

    /**
     * แปลงค่าวันที่เป็น d/m/Y สำหรับใส่ในไฟล์ Excel (ค่าว่างคืนสตริงว่าง)
     */
    private function excelDate($value): string
    {
        return $value ? \Carbon\Carbon::parse($value)->format('d/m/Y') : '';
    }

    /**
     * ข้อความสรุปเงื่อนไขค้นหาที่ใช้ export (แสดงใต้หัวเรื่องในไฟล์ Excel)
     */
    private function exportConditionText(): string
    {
        $parts = [];

        if (request()->filled('search')) {
            $parts[] = 'คำค้นหา: '.request('search');
        }

        if (request()->filled('company')) {
            $parts[] = 'แผนก: '.request('company');
        }

        $statusLabels = SemiPigment::$statusLabels;
        $parts[] = 'สถานะ: '.($statusLabels[request('status')] ?? 'ทุกสถานะ');

        if (request()->filled('date_start') || request()->filled('date_end')) {
            $fieldLabels = [
                'created_at' => 'วันที่ขอ',
                'order_date' => 'วันที่สั่ง',
                'want_date'  => 'วันที่ต้องการรับ',
            ];
            $field = $fieldLabels[request('date_field')] ?? $fieldLabels['created_at'];
            $start = request('date_start') ? $this->excelDate(request('date_start')) : '-';
            $end   = request('date_end') ? $this->excelDate(request('date_end')) : '-';

            $parts[] = $field.': '.$start.' ถึง '.$end;
        }

        return implode('  |  ', $parts);
    }

    /**
     * ฟอร์มแก้ไขรายการ Semi/Pigment (สำหรับ modal หน้ารออนุมัติ)
     */
    public function editForm()
    {
        $sp = SemiPigment::find(request('id'));

        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        $companies = ['CP', 'MB', 'DB', 'SPP'];

        $html = view('production-planning.semi-pigment.edit', compact('sp', 'companies'))->render();

        return response()->json([
            'status' => 200,
            'data'   => $html
        ]);
    }

    /**
     * นำข้อมูลที่อนุมัติแล้ว → สร้างแผนการผลิต (กดจากหน้าอนุมัติแล้ว)
     */
    public function convertplanning(Request $request)
    {
        $sp = SemiPigment::find($request->id);

        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        if ($sp->status !== SemiPigment::STATUS_APPROVED) {
            return response()->json(['status' => 500, 'message' => 'รายการนี้ยังไม่ได้อนุมัติ']);
        }

        if ($sp->result_planning_id) {
            return response()->json(['status' => 500, 'message' => 'มีการสร้างแผนการผลิตแล้ว']);
        }

        DB::beginTransaction();
        try {
            $planning = $this->createPlanningFromSemiPigment($sp);
            $sp->update(['result_planning_id' => $planning->id]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 500,
                'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
            ]);
        }

        return response()->json([
            'status'  => 200,
            'message' => 'สร้างแผนการผลิตสำเร็จ'
        ]);
    }

    /**
     * ต้นไม้สถานะแผนการผลิตที่สร้างจาก Semi (recursive)
     * - แสดงแผนการผลิต (planning_code, orderno, สถานะการผลิต, วันที่วางแผนผลิต) ที่ได้จาก semi นี้
     * - พร้อม semi_code / primary_color ของ semi
     * - ถ้าใต้แผนนั้นมี semi ย่อย → แสดงซ้อนลงไปเรื่อยๆ (recursive)
     * - รวมถึงตาราง pigment ของแต่ละแผน
     */
    public function planTree(Request $request)
    {
        $sp = SemiPigment::with('result_planning.planning_header')->find($request->id);

        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        $node = $this->buildSemiPlanNode($sp);

        $html = view('production-planning.planning.partials.semi-plan-tree', [
            'node'  => $node,
            'level' => 0,
        ])->render();

        return response()->json(['status' => 200, 'data' => $html]);
    }

    /**
     * สร้างโครงสร้างต้นไม้ของ semi 1 รายการ:
     *  - ข้อมูล semi (semi_code, primary_color, ...)
     *  - แผนการผลิตที่ได้ (result_planning) ถ้ามี
     *  - semi ย่อย + pigment ที่สร้างใต้แผนนั้น (recursive)
     * $depth ป้องกันการวนซ้ำลึกเกินไป (กันข้อมูลอ้างวนกันเป็น loop)
     */
    private function buildSemiPlanNode(SemiPigment $sp, int $depth = 0): array
    {
        $planning = $sp->result_planning;

        $childSemis    = [];
        $childPigments = [];

        if ($planning && $depth < 20) {
            $childSemis = SemiPigment::with('result_planning.planning_header')
                ->where('planning_id', $planning->id)
                ->where('type', 'semi')
                ->orderBy('id')
                ->get()
                ->map(fn (SemiPigment $child) => $this->buildSemiPlanNode($child, $depth + 1))
                ->toArray();

            $childPigments = Pigment::with('result_planning.planning_header')
                ->where('planning_id', $planning->id)
                ->orderBy('id')
                ->get()
                ->map(fn (Pigment $pg) => [
                    'id'             => $pg->id,
                    'order_date'     => $pg->order_date,
                    'want_date'      => $pg->want_date,
                    'custno'         => $pg->custno,
                    'itemno'         => $pg->itemno,
                    'weight_request' => $pg->weight_request,
                    'status'         => $pg->status,
                    'status_label'   => $pg->statusLabel(),
                    'plan_code'      => $pg->result_planning?->planning_header?->planning_code,
                    'plan_status'    => $pg->result_planning?->planning_status,
                ])
                ->toArray();
        }

        return [
            'semi' => [
                'id'            => $sp->id,
                'itemno'        => $sp->itemno,
                'semi_code'     => $sp->semi_code,
                'primary_color' => $sp->primary_color,
                'company'       => $sp->company,
                'status'        => $sp->status,
                'status_label'  => $sp->statusLabel(),
            ],
            'planning' => $planning ? [
                'id'              => $planning->id,
                'planning_code'   => $planning->planning_header?->planning_code,
                'orderno'         => $planning->planning_header?->orderno,
                'planning_status' => $planning->planning_status,
                // สถานะปิดงานของแผน (คอลัมน์ end_job ของ tb_planning)
                'end_job'         => $planning->end_job,
                'inplan'          => $planning->inplan,
            ] : null,
            'child_semis'    => $childSemis,
            'child_pigments' => $childPigments,
        ];
    }

    /* ===================== เพิ่ม / แก้ไข / ลบ จาก modal หน้า Planning Item ===================== */

    /**
     * เพิ่มรายการ Semi/Pigment (รออนุมัติ) — บันทึกลงฐานข้อมูลทันทีจาก modal
     */
    public function entryStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'planning_id' => 'required|exists:tb_planning,id',
            'type'        => 'required|in:semi,pigment',
            'itemno'      => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()]);
        }

        $planning = Planning::with('planning_header')->find($request->planning_id);
        if (!$planning) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบ Planning Item']);
        }

        $sp = SemiPigment::create(array_merge($this->entryFields($request), [
            'planning_id'        => $planning->id,
            'planning_header_id' => $planning->planning_header_id,
            'orderno'            => $planning->planning_header?->orderno,
            'type'               => $request->input('type'),
            'status'             => SemiPigment::STATUS_REQUEST,
        ]));

        return response()->json([
            'status'  => 200,
            'message' => 'เพิ่มรายการสำเร็จ',
            'data'    => $this->entryPayload($sp),
        ]);
    }

    /**
     * สร้าง Semi แบบกรอกเอง (จากหน้า Planning) — ไม่ผูกกับแผนการผลิตใดๆ
     * บันทึกเป็นสถานะ "รออนุมัติ" เพื่อเข้าสู่ขั้นตอนอนุมัติตามปกติ
     */
    public function standaloneStore(Request $request)
    {
        // ปุ่ม "สร้างแผน" ในหน้าวางแผน — role Sale / MK Admin ใช้ไม่ได้ (07/11/2569)
        if (\App\Services\AccessControl::isPlanningReadOnly()) {
            return response()->json(["status" => false, "message" => "สิทธิ์ของคุณดูแผนการผลิตได้อย่างเดียว ไม่สามารถสร้างแผนได้"], 403);
        }

        $validator = Validator::make($request->all(), [
            'itemno' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()]);
        }

        $sp = SemiPigment::create(array_merge($this->entryFields($request), [
            'planning_id'        => null,
            'planning_header_id' => null,
            'orderno'            => null,
            'type'               => 'semi',
            'status'             => SemiPigment::STATUS_REQUEST,
        ]));

        return response()->json([
            'status'  => 200,
            'message' => 'สร้าง Semi สำเร็จ เข้าสู่รายการรออนุมัติแล้ว',
            'data'    => $this->entryPayload($sp),
        ]);
    }

    /**
     * แก้ไขรายการ Semi/Pigment (เฉพาะที่ยัง "รออนุมัติ")
     */
    public function entryUpdate(Request $request)
    {
        $sp = SemiPigment::find($request->id);
        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        if ($sp->status !== SemiPigment::STATUS_REQUEST) {
            return response()->json(['status' => 500, 'message' => 'รายการนี้ถูกดำเนินการแล้ว แก้ไขไม่ได้']);
        }

        $validator = Validator::make($request->all(), [
            'itemno' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()]);
        }

        $sp->update($this->entryFields($request));

        return response()->json([
            'status'  => 200,
            'message' => 'แก้ไขรายการสำเร็จ',
            'data'    => $this->entryPayload($sp),
        ]);
    }

    /**
     * ลบรายการ Semi/Pigment (เฉพาะที่ยัง "รออนุมัติ")
     */
    public function entryDestroy(Request $request)
    {
        $sp = SemiPigment::find($request->id);
        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        if ($sp->status !== SemiPigment::STATUS_REQUEST) {
            return response()->json(['status' => 500, 'message' => 'รายการนี้ถูกดำเนินการแล้ว ลบไม่ได้']);
        }

        $sp->delete();

        return response()->json(['status' => 200, 'message' => 'ลบรายการสำเร็จ']);
    }

    /**
     * รับค่าฟิลด์ที่แก้ไขได้จาก modal → คอลัมน์ของ tb_semi_pigment
     */
    private function entryFields(Request $request): array
    {
        $val = fn ($k) => $request->filled($k) ? $request->input($k) : null;

        $weightRequest = $val('weight_request');
        // ถ้ายังไม่ระบุน้ำหนักที่จะผลิต ให้ใช้น้ำหนักที่จะใช้เป็นค่าเริ่มต้น
        $weightProduction = $val('weight_production') ?? $weightRequest;

        return [
            'company'             => $val('company'),
            'order_date'          => $val('mdate'),
            'want_date'           => $val('custwant'),
            'custno'              => $val('custno'),
            'itemno'              => $request->input('itemno'),
            'semi_code'           => $val('semi_code'),
            'primary_color'       => $val('primary_color'),
            'weight_request'      => $weightRequest,
            'balance'             => $val('balance'),
            'lot_no'              => $val('lot_no'),
            'retrospective'       => $val('retrospective'),
            'increase_production' => $val('increase_production'),
            'weight_production'   => $weightProduction,
            'red_bill_code'       => $val('red_bill_code'),
            'remark'              => $val('remark'),
        ];
    }

    /**
     * แปลงข้อมูล SemiPigment → โครงสร้างที่ฝั่ง JS (displayRow) ใช้สร้างแถวในตาราง
     */
    private function entryPayload(SemiPigment $sp): array
    {
        return [
            'id'                  => $sp->id,
            'company'             => $sp->company,
            'mdate'               => $sp->order_date ? substr($sp->order_date, 0, 10) : '',
            'custwant'            => $sp->want_date ? substr($sp->want_date, 0, 10) : '',
            'custno'              => $sp->custno,
            'itemno'              => $sp->itemno,
            'semi_code'           => $sp->semi_code,
            'primary_color'       => $sp->primary_color,
            'weight_request'      => $sp->weight_request,
            'balance'             => $sp->balance,
            'lot_no'              => $sp->lot_no,
            'retrospective'       => $sp->retrospective,
            'increase_production' => $sp->increase_production,
            'weight_production'   => $sp->weight_production,
            'red_bill_code'       => $sp->red_bill_code,
            'remark'              => $sp->remark,
        ];
    }

    /* ===================== อนุมัติ / ไม่อนุมัติ ===================== */

    /**
     * อนุมัติรายการ Semi/Pigment + สร้างแผนการผลิตให้อัตโนมัติในคราวเดียว (01/09/2569)
     *
     * เดิมการอนุมัติแค่เปลี่ยนสถานะ แล้วต้องไปกดปุ่ม "สร้างแผน" ในหน้าอนุมัติแล้วอีกที
     * ตอนนี้กดอนุมัติแล้วเรียก createPlanningFromSemiPigment() ต่อทันที (ตรรกะเดียวกับ convertplanning)
     * — ครอบด้วยทรานแซกชัน (tb_semi_pigment / tb_planning / tb_planning_header เป็น InnoDB)
     *   ถ้าสร้างแผนพลาดจะ rollback การอนุมัติกลับ ให้ผู้ใช้แก้แล้วกดใหม่ได้ ไม่เหลือสถานะค้างครึ่งทาง
     * — ปุ่ม "สร้างแผน" ในหน้าอนุมัติแล้วยังคงไว้ (convertplanning) สำหรับรายการเก่าที่อนุมัติแล้วแต่ยังไม่มีแผน
     */
    public function approve(Request $request)
    {
        $sp = SemiPigment::find($request->id);

        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        if ($sp->status !== SemiPigment::STATUS_REQUEST) {
            return response()->json(['status' => 500, 'message' => 'รายการนี้ดำเนินการไปแล้ว']);
        }

        $validator = Validator::make($request->all(), [
            'itemno' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()]);
        }

        DB::beginTransaction();
        try {
            // บันทึกข้อมูลฟอร์ม + เปลี่ยนสถานะเป็นอนุมัติในคราวเดียว
            $sp->update(array_merge($this->entryFields($request), [
                'status'        => SemiPigment::STATUS_APPROVED,
                'approver_code' => Auth::id(),
                'approve_date'  => now(),
            ]));

            // สร้างแผนการผลิตให้อัตโนมัติ (กัน race: ข้ามถ้ามีแผนอยู่แล้ว)
            if (!$sp->result_planning_id) {
                $planning = $this->createPlanningFromSemiPigment($sp);
                $sp->update(['result_planning_id' => $planning->id]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 500,
                'message' => 'อนุมัติไม่สำเร็จ (สร้างแผนการผลิตผิดพลาด): ' . $e->getMessage(),
            ]);
        }

        return response()->json([
            'status'  => 200,
            'message' => 'อนุมัติรายการและสร้างแผนการผลิตสำเร็จ'
        ]);
    }

    /**
     * ไม่อนุมัติรายการ Semi/Pigment
     */
    public function reject(Request $request)
    {
        $sp = SemiPigment::find($request->id);

        if (!$sp) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบรายการ']);
        }

        if ($sp->status !== SemiPigment::STATUS_REQUEST) {
            return response()->json(['status' => 500, 'message' => 'รายการนี้ดำเนินการไปแล้ว']);
        }

        $sp->update([
            'status'        => SemiPigment::STATUS_REJECT,
            'approver_code' => Auth::id(),
            'approve_date'  => now(),
        ]);

        return response()->json([
            'status'  => 200,
            'message' => 'ไม่อนุมัติรายการสำเร็จ'
        ]);
    }

    /* ===================== helpers ===================== */

    private function baseQuery()
    {
        $search  = request('search');
        $type    = request('type');
        $company = request('company'); // กรองแผนก (CP/MB/DB/SPP) แบบ exact จาก dropdown

        // ค้นหาช่วงวันที่: เลือกฟิลด์ได้เฉพาะ created_at (วันที่ขอ) / order_date (วันที่สั่ง) / want_date (วันที่ต้องการรับ)
        // ใช้ whitelist กัน SQL injection ที่ชื่อคอลัมน์ — ค่าเริ่มต้นตรงกับตัวเลือกแรกของ dropdown ในหน้า index
        $date_field = request('date_field');
        $date_field = in_array($date_field, ['created_at', 'order_date', 'want_date'], true) ? $date_field : 'created_at';
        $date_start = request('date_start');
        $date_end   = request('date_end');

        return SemiPigment::query()
            ->select(['tb_semi_pigment.*'])
            ->when(!empty($search), function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('itemno', 'LIKE', '%'.$search.'%')
                      ->orWhere('custno', 'LIKE', '%'.$search.'%')
                      ->orWhere('orderno', 'LIKE', '%'.$search.'%')
                      ->orWhere('company', 'LIKE', '%'.$search.'%')
                      // ค้นตามเลขที่ใบเบิก Red Bill ของ "งานผลิต" (tb_planning) ที่ผูกกับ Semi นี้ — คอลัมน์ (งาน) ที่แสดงในตาราง
                      // + รหัสสินค้า Item No. ของงานผลิตนั้น — คอลัมน์ "รหัสสินค้า Item No. (งาน)" ใน PDF/Excel (07/10/2569)
                      ->orWhereHas('planning', function ($q) use ($search) {
                          $q->where(function ($q) use ($search) {
                              $q->where('red_bill_code', 'LIKE', '%'.$search.'%')
                                ->orWhere('itemno', 'LIKE', '%'.$search.'%');
                          });
                      });
                });
            })
            ->when(!empty($type), fn ($q) => $q->where('type', $type))
            // กรองแผนก (company) แบบตรงตัว เมื่อเลือกจาก dropdown
            ->when(!empty($company), fn ($q) => $q->where('company', $company))
            // กรองช่วงวันที่ตามฟิลด์ที่เลือก — ระบุด้านเดียวหรือทั้งช่วงก็ได้
            ->when(!empty($date_start), function ($q) use ($date_field, $date_start) {
                $q->whereDate('tb_semi_pigment.'.$date_field, '>=', $date_start);
            })
            ->when(!empty($date_end), function ($q) use ($date_field, $date_end) {
                $q->whereDate('tb_semi_pigment.'.$date_field, '<=', $date_end);
            });
        // หมายเหตุ: ไม่ hard-code orderBy ที่นี่แล้ว — ให้ Yajra จัดการเรียงตามที่คลิกหัวคอลัมน์ในหน้า datatable
        // (ลำดับเริ่มต้นกำหนดเป็น default order ใน DataTables; ส่วน export Excel ใส่ orderBy id desc เองใน exportExcel())
    }

    /**
     * นิพจน์เรียงคอลัมน์ของ "งานผลิต" (tb_planning) ที่ Semi ผูกอยู่ — ใช้กับ orderColumn() ของ Yajra ($1 = asc/desc)
     * $col มาจากค่าคงที่ในโค้ดเท่านั้น (ไม่ได้รับจาก request)
     */
    private function jobSortSql(string $col): string
    {
        $sub = "(SELECT NULLIF(TRIM(p.`{$col}`), '') FROM tb_planning p WHERE p.id = tb_semi_pigment.planning_id)";

        return "ISNULL({$sub}), {$sub} \$1";
    }

    private function typeBadge(SemiPigment $row): string
    {
        $cls = $row->type === 'semi' ? 'bg-label-primary' : 'bg-label-success';
        return '<span class="badge '.$cls.'">'.strtoupper($row->type).'</span>';
    }

    private function statusBadge(SemiPigment $row): string
    {
        $cls = [
            SemiPigment::STATUS_REQUEST  => 'bg-label-warning',
            SemiPigment::STATUS_APPROVED => 'bg-label-success',
            SemiPigment::STATUS_REJECT   => 'bg-label-danger',
        ][$row->status] ?? 'bg-label-secondary';

        $badge = '<span class="badge '.$cls.'">'.$row->statusLabel().'</span>';

        // อนุมัติแล้ว → แสดงสถานะการสร้างแผนการผลิตต่อท้าย (ยังไม่สร้าง / สร้างแล้ว)
        if ($row->status === SemiPigment::STATUS_APPROVED) {
            $badge .= '<div class="mt-1">'.$this->planBadge($row).'</div>';
        }

        return $badge;
    }

    /**
     * ป้ายสถานะการสร้างแผนการผลิตของรายการที่อนุมัติแล้ว
     */
    private function planBadge(SemiPigment $row): string
    {
        if ($row->result_planning_id) {
            return '<span class="badge bg-label-success">สร้างแล้ว</span>';
        }
        return '<span class="badge bg-label-secondary">ยังไม่สร้าง</span>';
    }

    /**
     * ปุ่มในคอลัมน์ "จัดการ" — กำหนดตามสถานะของรายการ
     * - อนุมัติแล้ว: ดูรายละเอียด + สร้างแผนการผลิต (แบบหน้า "อนุมัติแล้ว")
     * - รออนุมัติ / ไม่อนุมัติ: แก้ไข / รายละเอียด
     */
    private function actionButtons(SemiPigment $row): string
    {
        if ($row->status === SemiPigment::STATUS_APPROVED) {
            // ใช้ modal "แก้ไข Semi" ตัวเดียวกัน (เปิดแบบอ่านอย่างเดียวตามสถานะ) แทน detail modal เดิม
            // — modal จะล็อกช่อง + ซ่อนปุ่มไม่อนุมัติ/อนุมัติ/บันทึก และแสดงผู้อนุมัติให้เองตามสถานะ
            $btn_view = '<button class="btn btn-sm btn-icon btn-label-primary me-2 btn_edit" data-id="'.$row->id.'" title="ดูรายละเอียด">
                            <i class="ti ti-eye ti-sm"></i>
                        </button>';

            if ($row->result_planning_id) {
                $btn_plan = '<button class="btn btn-sm btn-icon btn-label-secondary btn_create_plan" data-id="'.$row->id.'" title="สร้างแผนการผลิตแล้ว" disabled>
                                <i class="ti ti-checks ti-sm"></i>
                            </button>';
            } else {
                $btn_plan = '<button class="btn btn-sm btn-icon btn-label-warning btn_create_plan" data-id="'.$row->id.'" title="สร้างแผนการผลิต">
                                <i class="ti ti-download ti-sm"></i>
                            </button>';
            }

            return $btn_view.$btn_plan;
        }

        return '<button class="btn btn-sm btn-icon btn-warning btn_edit" data-id="'.$row->id.'" title="แก้ไข / รายละเอียด">
                    <i class="ti ti-pencil ti-sm"></i>
                </button>';
    }

    /**
     * นำข้อมูล Semi/Pigment ที่อนุมัติแล้ว → สร้าง PlanningHeader + Planning (แผนการผลิต)
     */
    private function createPlanningFromSemiPigment(SemiPigment $sp): Planning
    {
        $header = PlanningHeader::create([
            'planning_code'      => ($sp->orderno ?: 'SP') . '-' . strtoupper($sp->type) . '-' . $sp->id,
            'plan_type'          => $sp->type,
            'parent_planning_id' => $sp->planning_id,
            'company'            => $sp->company,
            'mdate'              => $sp->order_date,
            'custwant'           => $sp->want_date,
            'custno'             => $sp->custno,
            'orderno'            => $sp->orderno,
            'netqty'             => $sp->weight_production,
        ]);

        return Planning::create([
            'planning_header_id' => $header->id,
            'parent_planning_id' => $sp->planning_id,
            'plan_type'          => $sp->type,
            'itemno'             => $sp->itemno,
            'quantity'           => $sp->weight_production,
            'weight'             => $sp->weight_production,
            'mdate'              => $sp->order_date,
            'custwant'           => $sp->want_date,
            'red_bill_code'      => $sp->red_bill_code, // นำเลขใบเบิก (Red Bill) ของ semi มาใส่ให้แผนที่สร้าง (24/08/2569)
            'planning_remark'    => $sp->remark,        // นำหมายเหตุจาก semi มาใส่เป็นหมายเหตุวางแผน — เฉพาะตอนสร้างแผนใหม่ (22/09/2569)
        ]);
    }
}
