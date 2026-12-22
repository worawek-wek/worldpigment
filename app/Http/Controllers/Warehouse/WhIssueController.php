<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\WarehouseController;
use App\Models\WhDoc;
use App\Models\WhItem;
use App\Models\WhWarehouse;
use App\Services\WhProductionJob;
use App\Services\WhReserve;
use App\Services\WhStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * จอง / เบิก / จ่าย → เบิกเข้าผลิต (22/12/2569)
 * 1 ใบ = 1 งานผลิต (tb_planning) เบิกได้หลายใบต่องาน · ตัดแบบ FIFO ในคลังที่เลือก หรือระบุ Lot เอง
 */
class WhIssueController extends WhDocController
{
    private const MAX_LINES = 200;

    protected function docGroup(): string
    {
        return 'IS';
    }

    protected function labels(): array
    {
        return ['posted' => 'เบิกแล้ว', 'date' => 'วันที่เบิก', 'void' => 'ระบบจะคืนของที่เบิกในใบนี้กลับเข้าสต๊อกจุดเดิม กู้คืนไม่ได้'];
    }

    public function index()
    {
        return view('warehouse.issue.index', [
            'page' => WarehouseController::PAGES['issue'], 'labels' => $this->labels(), 'warehouses' => WhWarehouse::activeOptions(),
        ]);
    }

    public function jobs(Request $request)
    {
        return response()->json(WhProductionJob::search(trim((string) $request->q), max(1, (int) $request->page), false));
    }

    /** ข้อมูลงานที่เลือก + ส่วนผสมจากสูตร + ยอดที่เบิกไปแล้ว */
    public function job(Request $request)
    {
        $job = WhProductionJob::find((int) $request->id);
        if (!$job) {
            return response()->json(['message' => 'ไม่พบงานผลิต'], 404);
        }

        return response()->json([
            'job' => ['itemno' => $job->itemno, 'lot' => $job->lot, 'weight' => (float) $job->weight, 'machine' => $job->machine_no, 'dept' => $job->dept, 'ended' => $job->end_job === 'Y'],
            'formula' => WhProductionJob::formula($job),
            'issued' => WhProductionJob::lots($job->id)->groupBy('code')->map(fn ($g, $code) => [
                'code' => (string) $code, 'unit' => $g[0]->unit_name, 'issued' => (float) $g->sum('issued'), 'returned' => (float) $g->sum('returned'),
            ])->filter(fn ($r) => $r['issued'] > 0)->values(),
        ]);
    }

    /** สต๊อกที่เบิกได้ของสินค้า แยกตามคลังและ Lot เรียงตามลำดับ FIFO — ไม่รวมที่จองให้ใบสั่งซื้อ */
    public function itemStock(Request $request)
    {
        $item = WhItem::with('unit')->find((int) $request->id);
        if (!$item) {
            return response()->json(['message' => 'ไม่พบสินค้าในทะเบียน'], 404);
        }

        return response()->json([
            'unit' => $item->unit?->name, 'warehouse_id' => $item->warehouse_id,
            'bag_weight' => $item->bag_weight === null ? null : (float) $item->bag_weight,
            'stock' => WhReserve::available($item->id),
        ]);
    }

    public function store(Request $request)
    {
        $fail = fn ($m, $row = null) => response()->json(['status' => 422, 'message' => $m, 'row' => $row]);

        [$date, $error] = $this->docDate($request->doc_date);
        if ($error) {
            return $fail($error);
        }
        $job = WhProductionJob::find((int) $request->planning_id);
        if (!$job) {
            return $fail('กรุณาเลือกงานผลิต');
        }
        $remark = trim((string) $request->remark);
        if (mb_strlen($remark) > 255) {
            return $fail('หมายเหตุยาวได้ไม่เกิน 255 ตัวอักษร');
        }
        $rows = json_decode((string) $request->lines, true);
        if (!is_array($rows) || !$rows) {
            return $fail('ยังไม่มีรายการที่เบิก');
        }
        if (count($rows) > self::MAX_LINES) {
            return $fail('1 เอกสารมีได้ไม่เกิน ' . self::MAX_LINES . ' รายการ');
        }

        $items = WhItem::with('unit')->whereIn('id', array_column($rows, 'item_id'))->get()->keyBy('id');
        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        $lines = [];
        foreach (array_values($rows) as $n => $r) {
            $qty = str_replace(',', '', trim((string) ($r['qty'] ?? '')));
            $item = $items[(int) ($r['item_id'] ?? 0)] ?? null;
            $wh = (int) ($r['warehouse_id'] ?? 0);
            $anyLot = !is_array($r['lot'] ?? null);   // ระบุ Lot = [lot_no, grade] · ไม่ระบุ = ตัดตาม FIFO
            $error = match (true) {
                !$item => 'กรุณาเลือกสินค้า',
                !isset($warehouses[$wh]) => 'กรุณาเลือกคลัง',
                !is_numeric($qty) || $qty <= 0 || $qty > 99999999999 => 'จำนวนต้องมากกว่า 0',
                abs(round((float) $qty, (int) $item->unit?->decimals) - (float) $qty) > 1e-7 => 'หน่วย ' . $item->unit?->name . ' ใส่ทศนิยมได้ ' . (int) $item->unit?->decimals . ' ตำแหน่ง',
                default => null,
            };
            if ($error) {
                return $fail('รายการที่ ' . ($n + 1) . ': ' . $error, $n);
            }
            $lines[] = ['item_id' => $item->id, 'warehouse_id' => $wh, 'qty' => (float) $qty, 'any_lot' => $anyLot,
                'lot_no' => $anyLot ? null : ($r['lot'][0] ?? null), 'grade' => $anyLot ? null : ($r['lot'][1] ?? null), 'remark' => null];
        }

        return $this->post($request, fn ($key) => WhStock::issue([
            'doc_group' => $this->docGroup(), 'movement_code' => 'ISSUE_PROD', 'doc_date' => $date, 'planning_id' => $job->id,
            'ref_no' => WhProductionJob::ref($job), 'remark' => $remark ?: null, 'request_key' => $key,
        ], $lines), 'เบิกเรียบร้อย');
    }

    protected function showData(WhDoc $doc): array
    {
        return [
            'job' => WhProductionJob::find((int) $doc->planning_id),
            'printUrl' => route('warehouse.issue.pdf', ['id' => $doc->id]),
            'moves' => $this->moves($doc),
        ];
    }

    /** ใบเบิก A4 */
    public function pdf(Request $request)
    {
        $doc = WhDoc::where('doc_group', $this->docGroup())->findOrFail((int) $request->id);
        $job = WhProductionJob::find((int) $doc->planning_id);

        return $this->slip($doc, 'ใบเบิกวัตถุดิบเข้าผลิต', [
            'เลขที่ใบเบิก (Red Bill)' => $doc->ref_no, 'สินค้า' => $job?->itemno, 'Lot' => $job?->lot, 'เครื่อง' => $job?->machine_no,
        ], ['ผู้เบิก', 'ผู้จ่าย', 'ผู้รับ']);
    }
}
