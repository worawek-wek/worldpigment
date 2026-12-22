<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\WarehouseController;
use App\Models\WhDoc;
use App\Models\WhWarehouse;
use App\Services\WhProductionJob;
use App\Services\WhStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * จอง / เบิก / จ่าย → คืนเข้าคลัง (22/12/2569)
 * คืนได้เฉพาะ Lot ที่งานนั้นเบิกไป ไม่เกินยอดที่ยังไม่คืน · กลับเข้าชั้นต้นทุนเดิม
 */
class WhReturnController extends WhDocController
{
    protected function docGroup(): string
    {
        return 'RT';
    }

    protected function labels(): array
    {
        return ['posted' => 'คืนแล้ว', 'date' => 'วันที่คืน', 'void' => 'ระบบจะตัดยอดที่คืนในใบนี้ออกจากสต๊อก กู้คืนไม่ได้'];
    }

    public function index()
    {
        return view('warehouse.return.index', [
            'page' => WarehouseController::PAGES['return'], 'labels' => $this->labels(),
            'warehouses' => WhWarehouse::activeOptions(), 'locations' => WhLookupController::activeLocations(),
        ]);
    }

    public function jobs(Request $request)
    {
        return response()->json(WhProductionJob::search(trim((string) $request->q), max(1, (int) $request->page), true));
    }

    /** Lot ที่งานนี้เบิกไปและยังคืนได้ · ปลายทางเริ่มต้น = จุดที่เบิกออกมาล่าสุด */
    public function job(Request $request)
    {
        $job = WhProductionJob::find((int) $request->id);
        if (!$job) {
            return response()->json(['message' => 'ไม่พบงานผลิต'], 404);
        }
        $lots = WhProductionJob::lots($job->id)->filter(fn ($l) => round((float) $l->remain, 3) > 0);
        $from = DB::table('tb_wh_movement')->whereIn('id', $lots->pluck('last_id'))->get(['lot_id', 'warehouse_id', 'location_id'])->keyBy('lot_id');

        return response()->json([
            'job' => ['itemno' => $job->itemno, 'lot' => $job->lot, 'weight' => (float) $job->weight, 'ended' => $job->end_job === 'Y'],
            'lots' => $lots->map(fn ($l) => [
                'lot_id' => $l->lot_id, 'code' => $l->code, 'name' => $l->name, 'unit' => $l->unit_name, 'lot' => $l->lot_no, 'grade' => $l->grade,
                'bag' => $l->bag_weight === null ? null : (float) $l->bag_weight, 'issued' => (float) $l->issued, 'returned' => (float) $l->returned, 'remain' => (float) $l->remain,
                'warehouse_id' => $from[$l->lot_id]->warehouse_id ?? null, 'location_id' => $from[$l->lot_id]->location_id ?? 0,
            ])->values(),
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
            return $fail('ยังไม่ได้ใส่จำนวนที่คืน');
        }

        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        $locations = DB::table('tb_wh_location')->where('is_active', 'Y')->pluck('warehouse_id', 'id');
        $decimals = WhProductionJob::lots($job->id)->pluck('decimals', 'lot_id');
        $lines = [];
        foreach (array_values($rows) as $n => $r) {
            $qty = str_replace(',', '', trim((string) ($r['qty'] ?? '')));
            [$lot, $wh, $loc] = [(int) ($r['lot_id'] ?? 0), (int) ($r['warehouse_id'] ?? 0), (int) ($r['location_id'] ?? 0)];
            $error = match (true) {
                !isset($decimals[$lot]) => 'Lot นี้ไม่ได้เบิกในงานที่เลือก',
                !is_numeric($qty) || $qty <= 0 => 'จำนวนต้องมากกว่า 0',
                abs(round((float) $qty, (int) $decimals[$lot]) - (float) $qty) > 1e-7 => 'ใส่ทศนิยมได้ ' . (int) $decimals[$lot] . ' ตำแหน่ง',
                !isset($warehouses[$wh]) => 'กรุณาเลือกคลัง',
                $loc && (int) ($locations[$loc] ?? 0) !== $wh => 'จุดเก็บไม่อยู่ในคลังที่เลือก',
                default => null,
            };
            if ($error) {
                return $fail('รายการที่ ' . ($n + 1) . ': ' . $error, $n);
            }
            $lines[] = ['lot_id' => $lot, 'qty' => (float) $qty, 'warehouse_id' => $wh, 'location_id' => $loc, 'remark' => null];
        }

        return $this->post($request, fn ($key) => WhStock::giveBack([
            'doc_group' => $this->docGroup(), 'movement_code' => 'RETURN_PROD', 'doc_date' => $date, 'planning_id' => $job->id,
            'ref_no' => WhProductionJob::ref($job), 'remark' => $remark ?: null, 'request_key' => $key,
        ], $lines), 'คืนเข้าคลังเรียบร้อย');
    }

    protected function showData(WhDoc $doc): array
    {
        return ['job' => WhProductionJob::find((int) $doc->planning_id)];
    }
}
