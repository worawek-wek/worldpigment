<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\WarehouseController;
use App\Models\WhDoc;
use App\Models\WhWarehouse;
use App\Services\WhStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** ย้าย / ตรวจนับ / ปรับปรุง → ย้ายคลัง / ย้ายจุดเก็บ (22/12/2569) — ย้ายทั้งหมดหรือบางส่วนของ Lot · ต้นทุนและลำดับ FIFO คงเดิม */
class WhTransferController extends WhDocController
{
    private const MAX_LINES = 200;

    protected function docGroup(): string
    {
        return 'TR';
    }

    protected function labels(): array
    {
        return ['posted' => 'ย้ายแล้ว', 'date' => 'วันที่ย้าย', 'void' => 'ระบบจะย้ายของในใบนี้กลับที่เดิม กู้คืนไม่ได้'];
    }

    public function index()
    {
        return view('warehouse.transfer.index', [
            'page' => WarehouseController::PAGES['transfer'], 'labels' => $this->labels(),
            'warehouses' => WhWarehouse::activeOptions(), 'locations' => WhLookupController::activeLocations(),
        ]);
    }

    public function stock(Request $request)
    {
        return WhLookupController::stockRows($request, self::MAX_LINES);
    }

    public function store(Request $request)
    {
        $fail = fn ($m, $row = null) => response()->json(['status' => 422, 'message' => $m, 'row' => $row]);

        [$date, $error] = $this->docDate($request->doc_date);
        if ($error) {
            return $fail($error);
        }
        $remark = trim((string) $request->remark);
        if (mb_strlen($remark) > 255) {
            return $fail('หมายเหตุยาวได้ไม่เกิน 255 ตัวอักษร');
        }
        $rows = json_decode((string) $request->lines, true);
        if (!is_array($rows) || !$rows) {
            return $fail('ยังไม่ได้ใส่จำนวนที่ย้าย');
        }
        if (count($rows) > self::MAX_LINES) {
            return $fail('1 เอกสารมีได้ไม่เกิน ' . self::MAX_LINES . ' รายการ');
        }

        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        $locations = DB::table('tb_wh_location')->where('is_active', 'Y')->pluck('warehouse_id', 'id');
        $decimals = DB::table('tb_wh_stock as s')->join('tb_wh_item as i', 'i.id', '=', 's.item_id')->join('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->whereIn('s.id', array_column($rows, 'stock_id'))->pluck('u.decimals', 's.id');
        $lines = [];
        foreach (array_values($rows) as $n => $r) {
            $qty = str_replace(',', '', trim((string) ($r['qty'] ?? '')));
            [$id, $wh, $loc] = [(int) ($r['stock_id'] ?? 0), (int) ($r['warehouse_id'] ?? 0), (int) ($r['location_id'] ?? 0)];
            $error = match (true) {
                !isset($decimals[$id]) => 'ไม่พบสต๊อกต้นทาง',
                !is_numeric($qty) || $qty <= 0 => 'จำนวนต้องมากกว่า 0',
                abs(round((float) $qty, (int) $decimals[$id]) - (float) $qty) > 1e-7 => 'ใส่ทศนิยมได้ ' . (int) $decimals[$id] . ' ตำแหน่ง',
                !isset($warehouses[$wh]) => 'กรุณาเลือกคลังปลายทาง',
                $loc && (int) ($locations[$loc] ?? 0) !== $wh => 'จุดเก็บไม่อยู่ในคลังปลายทาง',
                default => null,
            };
            if ($error) {
                return $fail('รายการที่ ' . ($n + 1) . ': ' . $error, $n);
            }
            $lines[] = ['stock_id' => $id, 'qty' => (float) $qty, 'to_warehouse_id' => $wh, 'to_location_id' => $loc];
        }

        return $this->post($request, fn ($key) => WhStock::transfer([
            'doc_group' => $this->docGroup(), 'movement_code' => 'TRANSFER', 'doc_date' => $date, 'ref_no' => null, 'remark' => $remark ?: null, 'request_key' => $key,
        ], $lines), 'ย้ายเรียบร้อย');
    }

    protected function showData(WhDoc $doc): array
    {
        return ['dest' => DB::table('tb_wh_doc_line as l')->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'l.to_warehouse_id')
            ->leftJoin('tb_wh_location as c', 'c.id', '=', 'l.to_location_id')->where('l.doc_id', $doc->id)
            ->get(['l.id', 'w.code as wh', 'c.code as loc'])->mapWithKeys(fn ($r) => [$r->id => $r->wh . ($r->loc ? ' / ' . $r->loc : '')])->all()];
    }
}
