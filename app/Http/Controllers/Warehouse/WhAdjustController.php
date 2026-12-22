<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Models\WhItem;
use App\Models\WhWarehouse;
use App\Services\WhAdjust;
use App\Services\WhCount;
use App\Services\WhStock;
use App\Services\WhStockException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * ย้าย / ตรวจนับ / ปรับปรุง → ปรับปรุงยอดสต๊อก + อนุมัติปรับปรุงยอด (22/12/2569)
 * 2 เมนูใช้ controller เดียวกัน แยกด้วย route name (warehouse.adjust.* / warehouse.adjust-approve.*) = สิทธิ์แยก
 */
class WhAdjustController extends Controller
{
    private const MAX_LINES = 200;

    public function index(string $mode)
    {
        return view('warehouse.adjust.index', [
            'mode' => $mode, 'page' => WarehouseController::PAGES[$mode], 'warehouses' => WhWarehouse::activeOptions(), 'locations' => WhLookupController::activeLocations(),
            'reasons' => array_values(array_diff(WhAdjust::REASONS, ['ตรวจนับ'])),
        ]);
    }

    public function datatable(Request $request)
    {
        $q = DB::table('tb_wh_adjust as a')->select('a.*')
            ->selectRaw('(SELECT COUNT(*) FROM tb_wh_adjust_line l WHERE l.adjust_id = a.id) line_count')
            ->selectRaw('(SELECT SUM(l.qty * l.unit_cost) FROM tb_wh_adjust_line l WHERE l.adjust_id = a.id) amount');
        if (isset(WhAdjust::STATUSES[$request->status])) {
            $q->where('a.status', $request->status);
        }
        if ($s = trim((string) $request->search)) {
            $like = '%' . addcslashes($s, '\\%_') . '%';
            $q->where(fn ($w) => $w->where('a.adjust_no', 'like', $like)->orWhere('a.remark', 'like', $like)->orWhereExists(fn ($e) => $e->from('tb_wh_adjust_line as l')
                ->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')->whereColumn('l.adjust_id', 'a.id')->where(fn ($x) => $x->where('i.code', 'like', $like)->orWhere('l.lot_no', 'like', $like))));
        }
        if (empty($request->order)) {
            $q->orderByDesc('a.id');
        }

        return DataTables::of($q)
            ->editColumn('adjust_date', fn ($r) => Carbon::parse($r->adjust_date)->format('d/m/Y'))
            ->editColumn('amount', fn ($r) => number_format((float) $r->amount, 2))
            ->addColumn('status_label', fn ($r) => '<span class="badge bg-label-' . WhAdjust::STATUSES[$r->status][1] . '">' . WhAdjust::STATUSES[$r->status][0] . '</span>')
            ->rawColumns(['status_label'])->removeColumn('request_key')->make(true);
    }

    public function show(Request $request, string $mode)
    {
        $a = DB::table('tb_wh_adjust')->where('id', (int) $request->id)->first();
        abort_if(!$a, 404, 'ไม่พบใบขอปรับปรุงยอด');
        $lines = DB::table('tb_wh_adjust_line as l')->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'l.warehouse_id')->leftJoin('tb_wh_location as c', 'c.id', '=', 'l.location_id')
            ->leftJoin('tb_wh_stock as s', fn ($j) => $j->on('s.lot_id', '=', 'l.lot_id')->on('s.warehouse_id', '=', 'l.warehouse_id')->on('s.location_id', '=', 'l.location_id'))
            ->where('l.adjust_id', $a->id)->orderBy('l.line_no')
            ->get(['l.*', 'i.code', 'i.name', 'u.name as unit', 'w.code as wh', 'c.code as loc', 's.qty as now_qty']);

        return response()->json(['data' => view('warehouse.adjust.show', [
            'a' => $a, 'lines' => $lines, 'docs' => WhAdjust::docs($a->adjust_no), 'own' => WhAdjust::isOwn($a), 'canDecide' => $mode === 'adjust-approve' && $a->status === 'pending',
        ])->render()]);
    }

    public function stock(Request $request)
    {
        return WhLookupController::stockRows($request, self::MAX_LINES);
    }

    public function itemCost(Request $request)
    {
        $i = WhItem::with('unit')->findOrFail((int) $request->id);

        return response()->json(['unit' => $i->unit?->name, 'cost' => WhCount::guessCost($i->id, $i->code), 'warehouse_id' => $i->warehouse_id]);
    }

    /** lines: แถวจากสต๊อก {stock_id, from, to} หรือของที่ไม่มีในระบบ {item_id, lot_no, grade, warehouse_id, location_id, qty, cost} */
    public function store(Request $request)
    {
        $fail = fn ($m, $row = null) => response()->json(['status' => 422, 'message' => $m, 'row' => $row]);
        $num = fn ($v) => str_replace(',', '', trim((string) $v));

        $date = WhDocController::ymd($request->adjust_date);
        if (!$date || $date > now()->toDateString()) {
            return $fail('วันที่ไม่ถูกต้อง หรือเป็นวันในอนาคต');
        }
        $reason = (string) $request->reason;
        $remark = trim((string) $request->remark);
        if (!in_array($reason, WhAdjust::REASONS, true) || $reason === 'ตรวจนับ') {
            return $fail('กรุณาเลือกเหตุผล');
        }
        if (mb_strlen($remark) > 200 || ($reason === 'อื่น ๆ' && $remark === '')) {
            return $fail('เหตุผล "อื่น ๆ" ต้องใส่รายละเอียด (ไม่เกิน 200 ตัวอักษร)');
        }
        $rows = json_decode((string) $request->lines, true);
        if (!is_array($rows) || !$rows) {
            return $fail('ยังไม่มีรายการที่ปรับ');
        }
        if (count($rows) > self::MAX_LINES) {
            return $fail('1 ใบมีได้ไม่เกิน ' . self::MAX_LINES . ' รายการ');
        }

        $stock = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->whereIn('s.id', array_filter(array_column($rows, 'stock_id')))
            ->get(['s.*', 'l.lot_no', 'l.grade', 'l.unit_cost', 'l.bag_weight', 'l.received_date'])->keyBy('id');
        $items = WhItem::with('unit')->whereIn('id', $stock->pluck('item_id')->merge(array_filter(array_column($rows, 'item_id'))))->get()->keyBy('id');
        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        $locations = DB::table('tb_wh_location')->where('is_active', 'Y')->pluck('warehouse_id', 'id');

        $lines = [];
        $seen = [];
        foreach (array_values($rows) as $n => $r) {
            $sid = (int) ($r['stock_id'] ?? 0);
            $s = $stock[$sid] ?? null;
            $item = $items[$s ? $s->item_id : (int) ($r['item_id'] ?? 0)] ?? null;
            $dec = (int) $item?->unit?->decimals;
            $qty = $num($sid ? ($r['to'] ?? '') : ($r['qty'] ?? ''));
            [$wh, $loc, $lot, $grade, $cost] = [(int) ($r['warehouse_id'] ?? 0), (int) ($r['location_id'] ?? 0), trim((string) ($r['lot_no'] ?? '')), trim((string) ($r['grade'] ?? '')), $num($r['cost'] ?? '')];
            $error = match (true) {
                $sid && !$s => 'ไม่พบสต๊อกรายการนี้ กรุณาแสดงสต๊อกใหม่',
                $sid && isset($seen[$sid]) => 'รายการซ้ำ',
                !$item => 'กรุณาเลือกสินค้า',
                !is_numeric($qty) || $qty < 0 || $qty > 99999999999 => 'จำนวนไม่ถูกต้อง',
                abs(round((float) $qty, $dec) - (float) $qty) > 1e-7 => 'ใส่ทศนิยมได้ ' . $dec . ' ตำแหน่ง',
                $s && round((float) ($r['from'] ?? -1), 3) !== round((float) $s->qty, 3) => $item->code . ' ยอดในระบบเปลี่ยนเป็น ' . WhStock::num($s->qty) . ' แล้ว กรุณาแสดงสต๊อกใหม่',
                $s && round((float) $qty, 3) === round((float) $s->qty, 3) => 'ยอดใหม่เท่ากับยอดเดิม',
                $s && $date < $s->received_date => 'วันที่ปรับต้องไม่ก่อนวันที่รับเข้า (' . date('d/m/Y', strtotime($s->received_date)) . ')',
                !$sid && $qty <= 0 => 'จำนวนต้องมากกว่า 0',
                !$sid && !isset($warehouses[$wh]) => 'กรุณาเลือกคลัง',
                !$sid && $loc && (int) ($locations[$loc] ?? 0) !== $wh => 'จุดเก็บไม่อยู่ในคลังที่เลือก',
                !$sid && (!is_numeric($cost) || $cost < 0 || $cost > 9999999999) => 'กรุณากรอกต้นทุนต่อหน่วย (ไม่มีต้นทุนให้ใส่ 0)',
                mb_strlen($lot) > 50 || mb_strlen($grade) > 20 => 'Lot ยาวได้ 50 ตัว เกรดยาวได้ 20 ตัว',
                default => null,
            };
            if ($error) {
                return $fail('รายการที่ ' . ($n + 1) . ': ' . $error, $n);
            }
            $seen[$sid ?: 'n' . $n] = true;
            $lines[] = $s ? [
                'item_id' => $s->item_id, 'lot_id' => $s->lot_id, 'lot_no' => $s->lot_no, 'grade' => $s->grade, 'warehouse_id' => $s->warehouse_id, 'location_id' => $s->location_id,
                'qty' => round((float) $qty - (float) $s->qty, 3), 'unit_cost' => $s->unit_cost, 'bag_weight' => $s->bag_weight,
            ] : [
                'item_id' => $item->id, 'lot_id' => null, 'lot_no' => $lot ?: null, 'grade' => $grade ?: null, 'warehouse_id' => $wh, 'location_id' => $loc,
                'qty' => (float) $qty, 'unit_cost' => (float) $cost, 'bag_weight' => $item->bag_weight,
            ];
        }

        $key = mb_substr((string) $request->request_key, 0, 40) ?: null;
        if ($key && ($no = DB::table('tb_wh_adjust')->where('request_key', $key)->value('adjust_no'))) {
            return response()->json(['status' => 200, 'message' => 'ส่งขออนุมัติแล้ว เลขที่ ' . $no]);
        }
        try {
            $req = WhAdjust::request(['adjust_date' => $date, 'reason' => $reason, 'remark' => $remark ?: null, 'count_id' => null, 'request_key' => $key], $lines);
        } catch (WhStockException $e) {
            return $fail($e->getMessage());
        }

        return response()->json(['status' => 200, 'message' => 'ส่งขออนุมัติแล้ว เลขที่ ' . $req->no . ' — ยอดจะเปลี่ยนเมื่ออนุมัติ']);
    }

    public function decide(Request $request)
    {
        $approve = $request->action === 'approve';
        $remark = trim((string) $request->remark);
        if ((!$approve && $request->action !== 'reject') || mb_strlen($remark) > 255) {
            return response()->json(['status' => 422, 'message' => 'ข้อมูลไม่ถูกต้อง']);
        }
        if (!$approve && $remark === '') {
            return response()->json(['status' => 422, 'message' => 'กรุณาระบุเหตุผลที่ไม่อนุมัติ']);
        }
        try {
            $no = WhAdjust::decide((int) $request->id, $approve, $remark ?: null);
        } catch (WhStockException $e) {
            return response()->json(['status' => 422, 'message' => $e->getMessage()]);
        }

        return response()->json(['status' => 200, 'message' => ($approve ? 'อนุมัติ ' : 'ไม่อนุมัติ ') . $no . ' แล้ว']);
    }
}
