<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\WarehouseController;
use App\Models\WhDoc;
use App\Models\WhItem;
use App\Models\WhMovementType;
use App\Models\WhWarehouse;
use App\Services\WhItemSource;
use App\Services\WhStock;
use App\Services\WhStockException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * รับเข้าคลัง → รับเข้าอื่น ๆ (22/12/2569) — ยอดยกมา / คืนจากลูกค้า / อื่น ๆ (ที่ไม่ใช่ PO และการผลิต)
 * บันทึกแล้วมีผลกับสต๊อกทันที · แก้ไม่ได้ ต้องยกเลิกแล้วคีย์ใหม่ (Stock Card เห็นครบทั้ง 2 รายการ)
 */
class WhReceiveOtherController extends WhDocController
{
    private const MAX_LINES = 200;

    /** ประเภทรับเข้าที่มีหน้าของตัวเอง — ไม่ให้เลือกที่หน้านี้ */
    private const OTHER_PAGES = ['RCV_PO', 'RCV_FG', 'RETURN_PROD', 'ADJ_IN'];

    protected function docGroup(): string
    {
        return 'RO';
    }

    /** ประเภทที่เลือกได้ (ประเภทที่ต้องอนุมัติยังเลือกไม่ได้ — ขั้นอนุมัติจะมากับหน้าปรับปรุงยอด) */
    private function types()
    {
        return WhMovementType::where('direction', 'IN')->where('is_active', 'Y')->where('need_approval', 'N')
            ->whereNotIn('code', self::OTHER_PAGES)->orderBy('sort')->pluck('name', 'code');
    }

    public function index()
    {
        return view('warehouse.receive-other.index', [
            'page'       => WarehouseController::PAGES['receive-other'],
            'labels'     => $this->labels(),
            'types'      => $this->types(),
            'warehouses' => WhWarehouse::activeOptions(),
            'locations'  => WhLookupController::activeLocations(),
        ]);
    }

    /** ข้อมูลของสินค้าที่เลือกในฟอร์ม — รวมราคาทุนตั้งต้นจากเมนูราคาทุน */
    public function itemInfo(Request $request)
    {
        $i = WhItem::with('unit')->find((int) $request->id);
        if (!$i) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบสินค้าในทะเบียน'], 404);
        }

        return response()->json([
            'unit' => $i->unit?->name, 'decimals' => (int) $i->unit?->decimals,
            'bag_weight' => $i->bag_weight === null ? null : (float) $i->bag_weight,
            'warehouse_id' => $i->warehouse_id, 'cost' => WhItemSource::cost($i->code),
        ]);
    }

    public function store(Request $request)
    {
        $fail = fn ($m, $row = null) => response()->json(['status' => 422, 'message' => $m, 'row' => $row]);

        [$date, $error] = $this->docDate($request->doc_date);
        if ($error) {
            return $fail($error);
        }
        if (!$this->types()->has((string) $request->movement_code)) {
            return $fail('กรุณาเลือกประเภทการรับเข้า');
        }
        $ref = trim((string) $request->ref_no);
        $remark = trim((string) $request->remark);
        if (mb_strlen($ref) > 50 || mb_strlen($remark) > 255) {
            return $fail('เลขที่อ้างอิงยาวได้ 50 ตัว หมายเหตุยาวได้ 255 ตัว');
        }

        $rows = json_decode((string) $request->lines, true);
        if (!is_array($rows) || !$rows) {
            return $fail('ยังไม่มีรายการสินค้า');
        }
        if (count($rows) > self::MAX_LINES) {
            return $fail('1 เอกสารมีได้ไม่เกิน ' . self::MAX_LINES . ' รายการ');
        }

        $items = WhItem::with('unit')->whereIn('id', array_column($rows, 'item_id'))->where('is_active', 'Y')->get()->keyBy('id');
        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        $locations = DB::table('tb_wh_location')->where('is_active', 'Y')->pluck('warehouse_id', 'id');

        $lines = [];
        foreach (array_values($rows) as $n => $r) {
            $at = 'รายการที่ ' . ($n + 1) . ': ';
            $num = fn ($k) => str_replace(',', '', trim((string) ($r[$k] ?? '')));
            [$qty, $cost, $bag] = [$num('qty'), $num('unit_cost'), $num('bag_weight')];
            $item = $items[(int) ($r['item_id'] ?? 0)] ?? null;
            $wh = (int) ($r['warehouse_id'] ?? 0);
            $loc = (int) ($r['location_id'] ?? 0);
            $lot = trim((string) ($r['lot_no'] ?? ''));
            $lineRemark = trim((string) ($r['remark'] ?? ''));

            $error = match (true) {
                !$item => 'กรุณาเลือกสินค้า (หรือสินค้าถูกปิดใช้งาน)',
                !isset($warehouses[$wh]) => 'กรุณาเลือกคลัง',
                $loc && (int) ($locations[$loc] ?? 0) !== $wh => 'จุดเก็บไม่อยู่ในคลังที่เลือก',
                !is_numeric($qty) || $qty <= 0 || $qty > 99999999999 => 'จำนวนต้องมากกว่า 0',
                abs(round((float) $qty, (int) $item->unit?->decimals) - (float) $qty) > 1e-7 => 'หน่วย ' . $item->unit?->name . ' ใส่ทศนิยมได้ ' . (int) $item->unit?->decimals . ' ตำแหน่ง',
                !is_numeric($cost) || $cost < 0 || $cost > 9999999999 => 'กรุณากรอกต้นทุนต่อหน่วย (ไม่มีต้นทุนให้ใส่ 0)',
                $bag !== '' && (!is_numeric($bag) || $bag <= 0 || $bag > 99999999) => 'น้ำหนักต่อถุงต้องมากกว่า 0',
                mb_strlen($lot) > 50 => 'Lot ยาวได้ไม่เกิน 50 ตัวอักษร',
                mb_strlen($lineRemark) > 255 => 'หมายเหตุยาวได้ไม่เกิน 255 ตัวอักษร',
                default => null,
            };
            if ($error) {
                return $fail($at . $error, $n);
            }

            $lines[] = [
                'item_id' => $item->id, 'lot_no' => $lot ?: null, 'warehouse_id' => $wh, 'location_id' => $loc,
                'qty' => (float) $qty, 'bag_weight' => $bag === '' ? null : (float) $bag, 'unit_cost' => (float) $cost,
                'remark' => $lineRemark ?: null,
            ];
        }

        $key = mb_substr((string) $request->request_key, 0, 40) ?: null;
        try {
            $doc = WhStock::receive([
                'doc_group' => $this->docGroup(), 'movement_code' => $request->movement_code, 'doc_date' => $date,
                'ref_no' => $ref ?: null, 'remark' => $remark ?: null, 'request_key' => $key,
            ], $lines);
        } catch (WhStockException $e) {
            return $fail($e->getMessage());
        } catch (QueryException $e) {
            // กดบันทึกซ้ำ (request_key ชน) = ใบแรกบันทึกไปแล้ว
            if ($key && ($doc = WhDoc::where('request_key', $key)->first())) {
                return response()->json(['status' => 200, 'message' => 'บันทึกแล้ว เลขที่ ' . $doc->doc_no, 'doc_no' => $doc->doc_no]);
            }
            throw $e;
        }

        return response()->json(['status' => 200, 'message' => 'รับเข้าเรียบร้อย เลขที่ ' . $doc->doc_no, 'doc_no' => $doc->doc_no]);
    }
}
