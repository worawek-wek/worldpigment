<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Models\WhItem;
use App\Models\WhWarehouse;
use App\Services\AccessControl;
use App\Services\WhPeriod;
use App\Services\WhReport;
use App\Services\WhTrace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

/** ภาพรวมคลังสินค้า / ติดตาม Lot / รายงานคลังสินค้า (22/12/2569) — อ่านอย่างเดียว */
class WhReportController extends Controller
{
    private const SCREEN_ROWS = 1000;
    private const PDF_ROWS = 3000;

    // ───────────────────────────── ภาพรวม ─────────────────────────────

    public function dashboard()
    {
        $value = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->join('tb_wh_warehouse as w', 'w.id', '=', 's.warehouse_id')->where('s.qty', '>', 0)
            ->groupBy('w.id', 'w.code', 'w.name', 'w.sort')->orderBy('w.sort')->orderBy('w.code')
            ->selectRaw('w.id, w.code, w.name, COUNT(DISTINCT s.item_id) items, SUM(s.qty * l.unit_cost) amount, SUM(IF(l.received_date <= ?, s.qty * l.unit_cost, 0)) old', [now()->subDays(180)->toDateString()])->get();
        $low = DB::table('tb_wh_item as i')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')->leftJoinSub(DB::table('tb_wh_stock')->groupBy('item_id')->selectRaw('item_id, SUM(qty) qty'), 's', 's.item_id', '=', 'i.id')
            ->where('i.is_active', 'Y')->whereNotNull('i.min_stock')->whereRaw('IFNULL(s.qty, 0) <= i.min_stock');
        $months = array_slice(WhPeriod::months(), 0, 6);

        return view('warehouse.dashboard', [
            'page' => WarehouseController::PAGES['dashboard'], 'value' => $value, 'items' => DB::table('tb_wh_stock')->where('qty', '>', 0)->distinct()->count('item_id'),
            'lowCount' => (clone $low)->count(), 'low' => $low->selectRaw('i.id, i.code, i.name, i.min_stock, u.name unit, IFNULL(s.qty, 0) qty')->orderByRaw('IFNULL(s.qty, 0) / NULLIF(i.min_stock, 0)')->orderBy('i.code')->limit(10)->get(),
            'tasks' => $this->tasks(), 'months' => $months,
            'docs' => DB::table('tb_wh_doc as d')->leftJoin('tb_wh_movement_type as t', 't.code', '=', 'd.movement_code')->orderByDesc('d.id')->limit(10)
                ->get(['d.doc_no', 'd.doc_date', 'd.status', 'd.ref_no', 'd.orderno', 'd.created_by_name', 't.name as type']),
        ]);
    }

    /** งานที่รอทำ — [ข้อความ, จำนวน, slug] ลิงก์เฉพาะหน้าที่ผู้ใช้มีสิทธิ์ */
    private function tasks(): array
    {
        $end = now()->startOfMonth()->subDay()->toDateString();
        $next = WhPeriod::next(WhPeriod::closedTo());
        $unclosed = $next && $next <= substr($end, 0, 7) ? \Carbon\Carbon::parse($next . '-01')->diffInMonths(now()->startOfMonth()) : 0;
        $rows = [
            ['สินค้าจากการผลิตรอรับเข้า', DB::table('tb_planning_warehouse as s')->join('tb_planning as p', 'p.id', '=', 's.planning_id')->leftJoin('tb_wh_fg_receipt as k', 'k.planning_warehouse_id', '=', 's.id')
                ->whereNull('k.planning_warehouse_id')->where('s.weight_warehouse', '>', 0)->count(), 'รายการ', 'receive-fg'],
            ['ใบขอปรับปรุงยอดรออนุมัติ', DB::table('tb_wh_adjust')->where('status', 'pending')->count(), 'ใบ', AccessControl::canAccessRoute('warehouse.adjust-approve.index') ? 'adjust-approve' : 'adjust'],
            ['ใบตรวจนับที่ยังไม่สรุปผล', DB::table('tb_wh_count')->where('status', 'counting')->count(), 'ใบ', 'count'],
            ['ใบสั่งซื้อที่จองของไว้รอจ่าย', DB::table('tb_wh_reservation')->whereRaw(\App\Services\WhReserve::OPEN_SQL . ' > 0')->distinct()->count('orderno'), 'ใบ', 'dispatch'],
            ['เดือนที่จบแล้วยังไม่ปิดงวด', $unclosed, 'เดือน', 'period-close'],
        ];

        return array_map(fn ($r) => (object) ['text' => $r[0], 'n' => $r[1], 'unit' => $r[2], 'url' => AccessControl::canAccessRoute("warehouse.{$r[3]}.index") ? route("warehouse.{$r[3]}.index") : null], $rows);
    }

    // ───────────────────────────── ติดตาม Lot ─────────────────────────────

    public function trace(Request $request)
    {
        $q = trim((string) $request->q);
        $itemId = (int) $request->item;
        $found = $q === '' ? collect() : WhTrace::search($q);
        // เจอ Lot ตรงตัวเพียงรายการเดียว = เปิดให้เลย
        $exact = $found->filter(fn ($r) => mb_strtoupper($r->lot_no) === mb_strtoupper($q));
        if (!$itemId && ($exact->count() === 1 || $found->count() === 1)) {
            $one = $exact->count() === 1 ? $exact->first() : $found->first();
            [$itemId, $lot] = [$one->item_id, $one->lot_no];
        }
        $lot ??= $q;

        return view('warehouse.trace', ['page' => WarehouseController::PAGES['lot-trace'], 'q' => $q, 'found' => $found, 'd' => $itemId ? WhTrace::detail($itemId, $lot) : null, 'picked' => (bool) $itemId]);
    }

    // ───────────────────────────── รายงาน ─────────────────────────────

    public function index()
    {
        return view('warehouse.report.index', [
            'page' => WarehouseController::PAGES['report'], 'types' => WhReport::TYPES, 'itemTypes' => WhItem::TYPES,
            'warehouses' => WhWarehouse::orderBy('sort')->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => $w->code . ' - ' . $w->name]),
        ]);
    }

    /** @return array|string ข้อมูลรายงาน หรือข้อความผิดพลาด */
    private function data(Request $request)
    {
        $type = (string) $request->report;
        if (!isset(WhReport::TYPES[$type])) {
            return 'กรุณาเลือกรายงาน';
        }
        [$from, $to] = [WhDocController::ymd($request->date_from), WhDocController::ymd($request->date_to)];
        if (in_array('date', WhReport::TYPES[$type][1], true) && (!$from || !$to || $from > $to)) {
            return 'ช่วงวันที่ไม่ถูกต้อง';
        }

        return ['type' => $type, 'title' => WhReport::TYPES[$type][0]] + WhReport::build($type, $request, $from ?? now()->toDateString(), $to ?? now()->toDateString());
    }

    public function table(Request $request)
    {
        $d = $this->data($request);

        return response()->json(is_string($d) ? ['status' => 422, 'message' => $d]
            : ['status' => 200, 'data' => view('warehouse.report.table', $d + ['max' => self::SCREEN_ROWS, 'total' => WhReport::total($d['cols'], $d['rows'])])->render()]);
    }

    public function excel(Request $request)
    {
        $d = $this->data($request);
        abort_if(is_string($d), 422, is_string($d) ? $d : '');
        $format = ['int' => '#,##0', 'qty' => '#,##0.###', 'cost' => '#,##0.00', 'money' => '#,##0.00'];
        $cols = array_map(fn ($c) => array_merge([$c[0], fn ($r) => !isset($r->{$c[1]}) ? null : (isset($format[$c[2]]) ? (float) $r->{$c[1]} : WhReport::show($r->{$c[1]}, $c[2]))], isset($format[$c[2]]) ? [$format[$c[2]]] : []), $d['cols']);

        return WhStockReportController::excel('รายงาน', $d['title'], $d['sub'], $cols, $d['rows']->concat([WhReport::total($d['cols'], $d['rows'])]), 'warehouse-' . $d['type']);
    }

    public function pdf(Request $request)
    {
        $d = $this->data($request);
        abort_if(is_string($d), 422, is_string($d) ? $d : '');
        abort_if($d['rows']->count() > self::PDF_ROWS, 422, 'รายงานมีเกิน ' . number_format(self::PDF_ROWS) . ' แถว กรุณาใช้ Excel หรือเลือกเงื่อนไขให้แคบลง');
        ini_set('pcre.backtrack_limit', '10000000');
        ini_set('memory_limit', '512M');
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4-L', 'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 10, 'margin_bottom' => 12]);
        $pdf->autoScriptToLang = true;
        $pdf->autoLangToFont = true;
        $pdf->SetTitle($d['title']);
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:9px">{PAGENO}/{nbpg}</div>');
        $pdf->WriteHTML(view('warehouse.report.pdf', $d + ['total' => WhReport::total($d['cols'], $d['rows'])])->render());

        return response($pdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="warehouse-' . $d['type'] . '.pdf"']);
    }
}
