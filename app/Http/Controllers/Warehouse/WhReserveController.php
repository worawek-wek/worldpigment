<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Services\WhOrder;
use App\Services\WhReserve;
use App\Services\WhStock;
use App\Services\WhStockException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/** จอง / เบิก / จ่าย → จองสินค้า (22/12/2569) — จองให้ใบสั่งซื้อ ไม่มีผลกับยอดคงเหลือ แต่ลดยอดพร้อมใช้ */
class WhReserveController extends Controller
{
    public function index()
    {
        return view('warehouse.reserve.index', ['page' => WarehouseController::PAGES['reserve']]);
    }

    public function datatable(Request $request)
    {
        $open = '(r.qty - r.qty_out - r.qty_released)';
        $q = DB::table('tb_wh_reservation as r')->join('tb_wh_item as i', 'i.id', '=', 'r.item_id')->join('tb_wh_lot as l', 'l.id', '=', 'r.lot_id')
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->select('r.id', 'r.orderno', 'r.qty', 'r.qty_out', 'r.qty_released', 'r.created_at', 'r.created_by_name', 'r.release_reason', 'r.released_by_name', 'i.code', 'i.name', 'l.lot_no', 'l.grade', 'u.name as unit')
            ->selectRaw("$open as open_qty");
        if ($request->status === 'open' || $request->status === 'closed') {
            $q->whereRaw($open . ($request->status === 'open' ? ' > 0' : ' <= 0'));
        }
        if ($s = trim((string) $request->search)) {
            $like = '%' . addcslashes($s, '\\%_') . '%';
            $q->where(fn ($w) => $w->where('r.orderno', 'like', $like)->orWhere('i.code', 'like', $like)->orWhere('l.lot_no', 'like', $like));
        }
        if (empty($request->order)) {
            $q->orderByDesc('r.id');
        }

        return DataTables::of($q)
            ->editColumn('qty', fn ($r) => WhStock::num($r->qty))->editColumn('qty_out', fn ($r) => WhStock::num($r->qty_out))
            ->editColumn('qty_released', fn ($r) => WhStock::num($r->qty_released))->editColumn('open_qty', fn ($r) => WhStock::num($r->open_qty))
            ->editColumn('created_at', fn ($r) => Carbon::parse($r->created_at)->format('d/m/Y H:i'))
            ->addColumn('is_open', fn ($r) => (float) $r->open_qty > 0)
            ->make(true);
    }

    public function orders(Request $request)
    {
        return response()->json(WhOrder::search(trim((string) $request->q), max(1, (int) $request->page)));
    }

    public function order(Request $request)
    {
        $order = WhOrder::find(trim((string) $request->id));

        return $order ? response()->json(WhOrder::detail($order)) : response()->json(['message' => 'ไม่พบใบสั่งซื้อ'], 404);
    }

    public function store(Request $request)
    {
        $fail = fn ($m, $row = null) => response()->json(['status' => 422, 'message' => $m, 'row' => $row]);
        $order = WhOrder::find(trim((string) $request->orderno));
        if (!$order) {
            return $fail('กรุณาเลือกใบสั่งซื้อ');
        }
        $remark = trim((string) $request->remark);
        if (mb_strlen($remark) > 255) {
            return $fail('หมายเหตุยาวได้ไม่เกิน 255 ตัวอักษร');
        }
        [$lines, $error, $row] = WhOrder::parseLines($order, $request->lines);
        if ($error) {
            return $fail($error, $row);
        }
        try {
            WhReserve::reserve($order->Orderno, $lines, $remark ?: null, mb_substr((string) $request->request_key, 0, 40) ?: null);
        } catch (WhStockException $e) {
            return $fail($e->getMessage());
        }

        return response()->json(['status' => 200, 'message' => 'จองให้ ' . $order->Orderno . ' เรียบร้อย']);
    }

    public function release(Request $request)
    {
        $reason = trim((string) $request->reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return response()->json(['status' => 422, 'message' => 'กรุณาระบุเหตุผลที่ปลดจอง (ไม่เกิน 255 ตัวอักษร)']);
        }
        $n = WhReserve::release([(int) $request->id], $reason);

        return response()->json($n ? ['status' => 200, 'message' => 'ปลดจองแล้ว'] : ['status' => 422, 'message' => 'รายการนี้ไม่มียอดจองค้างแล้ว']);
    }
}
