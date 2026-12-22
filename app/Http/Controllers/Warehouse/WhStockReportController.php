<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Models\WhItem;
use App\Models\WhMovementType;
use App\Models\WhWarehouse;
use App\Services\WhReserve;
use App\Services\WhStock;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Yajra\DataTables\Facades\DataTables;

/** สอบถามสต๊อก → ยอดคงเหลือ / Stock Card (22/12/2569) — อ่านอย่างเดียว */
class WhStockReportController extends Controller
{
    /** ระดับการแสดงยอด */
    public const LEVELS = [
        'item'      => 'สรุปตามสินค้า',
        'warehouse' => 'แยกตามคลัง',
        'lot'       => 'แยกตาม Lot และจุดเก็บ',
    ];

    private const CARD_LIMIT = 5000;

    // ───────────────────────────── ยอดคงเหลือ ─────────────────────────────

    public function balance()
    {
        return view('warehouse.stock.balance', [
            'page' => WarehouseController::PAGES['stock-balance'], 'levels' => self::LEVELS, 'types' => WhItem::TYPES,
            'warehouses' => WhWarehouse::orderBy('sort')->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => $w->code . ' - ' . $w->name]),
            'locations' => WhLookupController::activeLocations(),
        ]);
    }

    private function level(Request $r): string
    {
        return isset(self::LEVELS[$r->level]) ? $r->level : 'item';
    }

    private function showsReserved(Request $r): bool
    {
        return $this->level($r) === 'item' && !(int) $r->warehouse_id;
    }

    /** ยอดคงเหลือตามระดับที่เลือก — ห่อเป็น subquery ให้ sort/นับจากชื่อคอลัมน์ผลลัพธ์ได้ */
    private function balanceQuery(Request $r): Builder
    {
        $level = $this->level($r);
        $bag = 'IF(l.bag_weight > 0, FLOOR(s.qty / l.bag_weight), 0)';

        $s = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->where('s.qty', '<>', 0)
            ->when((int) $r->warehouse_id, fn ($q, $v) => $q->where('s.warehouse_id', $v))
            ->when((int) $r->location_id, fn ($q, $v) => $q->where('s.location_id', $v))
            ->select('s.item_id')
            ->selectRaw("SUM(s.qty) qty, SUM(s.qty * l.unit_cost) amount, MAX(l.bag_weight) bag_weight, SUM($bag) bags, SUM(s.qty - $bag * IFNULL(l.bag_weight, 0)) loose")
            ->groupBy('s.item_id');
        if ($level !== 'item') {
            $s->addSelect('s.warehouse_id')->groupBy('s.warehouse_id');
        }
        if ($level === 'lot') {
            $s->addSelect('s.location_id', 's.lot_id', 'l.lot_no', 'l.grade', 'l.received_date')
                ->groupBy('s.location_id', 's.lot_id', 'l.lot_no', 'l.grade', 'l.received_date');
        }

        $q = DB::table('tb_wh_item as i')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->select('i.id as item_id', 'i.code', 'i.name', 'i.item_type', 'i.min_stock', 'u.name as unit_name', 'u.code as unit_code', 's.bag_weight', 's.bags', 's.loose')
            ->selectRaw('IFNULL(s.qty, 0) qty, IFNULL(s.amount, 0) amount, IF(s.qty > 0, s.amount / s.qty, NULL) avg_cost');

        // จอง / พร้อมใช้ มีความหมายเฉพาะยอดรวมทุกคลัง (การจองไม่ผูกคลัง)
        if ($this->showsReserved($r)) {
            $rv = DB::table('tb_wh_reservation')->groupBy('item_id')->selectRaw('item_id, SUM(' . WhReserve::OPEN_SQL . ') reserved');
            $q->leftJoinSub($rv, 'rv', 'rv.item_id', '=', 'i.id')->selectRaw('IFNULL(rv.reserved, 0) reserved, IFNULL(s.qty, 0) - IFNULL(rv.reserved, 0) ready');
        } else {
            $q->selectRaw('NULL reserved, NULL ready');
        }

        // เฉพาะระดับสินค้าที่ดูของหมด / ใกล้หมดได้ (ต้องเห็นรหัสที่ไม่มียอดด้วย)
        $show = $level === 'item' ? (string) $r->show : '';
        $q->joinSub($s, 's', 's.item_id', '=', 'i.id', in_array($show, ['all', 'low'], true) ? 'left' : 'inner');
        if ($show === 'low') {
            $q->whereNotNull('i.min_stock')->whereRaw('IFNULL(s.qty, 0) <= i.min_stock');
        }
        if ($show === 'all') {
            $q->where(fn ($w) => $w->where('i.is_active', 'Y')->orWhere('s.qty', '<>', 0));
        }

        if ($level !== 'item') {
            $q->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 's.warehouse_id')->addSelect('w.code as wh_code');
        }
        if ($level === 'lot') {
            $q->leftJoin('tb_wh_location as c', 'c.id', '=', 's.location_id')->addSelect('c.code as loc_code', 's.lot_no', 's.grade', 's.received_date', 's.lot_id');
        }
        if (isset(WhItem::TYPES[$r->item_type])) {
            $q->where('i.item_type', $r->item_type);
        }
        if ($t = trim((string) $r->search)) {
            $like = '%' . addcslashes($t, '\\%_') . '%';
            $q->where(fn ($w) => $w->where('i.code', 'like', $like)->orWhere('i.name', 'like', $like)
                ->when($level === 'lot', fn ($x) => $x->orWhere('s.lot_no', 'like', $like)));
        }

        return DB::query()->fromSub($q, 'x');
    }

    private function balanceOrder(Builder $q, string $level): Builder
    {
        $q->orderBy('code');
        if ($level !== 'item') {
            $q->orderBy('wh_code');
        }
        if ($level === 'lot') {
            $q->orderBy('received_date')->orderBy('lot_id');   // = ลำดับที่ FIFO จะตัด
        }

        return $q;
    }

    public function balanceData(Request $request)
    {
        $level = $this->level($request);
        $q = $this->balanceQuery($request);
        $sum = (clone $q)->selectRaw("COUNT(DISTINCT item_id) items, SUM(amount) amount, SUM(IF(unit_code = 'KG', qty, 0)) kg")->first();
        if (empty($request->order)) {
            $this->balanceOrder($q, $level);
        }

        return DataTables::of($q)
            ->addColumn('type_label', fn ($r) => WhItem::TYPES[$r->item_type] ?? $r->item_type)
            ->addColumn('bag_text', fn ($r) => $r->bag_weight > 0 ? WhStock::bagLoose($r->bags, $r->loose) : '-')
            ->addColumn('is_low', fn ($r) => $level === 'item' && $r->min_stock !== null && (float) $r->qty <= (float) $r->min_stock)
            ->editColumn('qty', fn ($r) => WhStock::num($r->qty))
            ->editColumn('reserved', fn ($r) => $r->reserved === null ? '-' : WhStock::num($r->reserved))
            ->editColumn('ready', fn ($r) => $r->ready === null ? '-' : WhStock::num($r->ready))
            ->editColumn('min_stock', fn ($r) => $r->min_stock === null ? '-' : WhStock::num($r->min_stock))
            ->editColumn('avg_cost', fn ($r) => $r->avg_cost === null ? '-' : number_format((float) $r->avg_cost, 2))
            ->editColumn('amount', fn ($r) => number_format((float) $r->amount, 2))
            ->addColumn('wh_code', fn ($r) => $r->wh_code ?? '-')
            ->addColumn('loc_code', fn ($r) => $r->loc_code ?? '-')
            ->addColumn('lot_no', fn ($r) => $r->lot_no ?? '-')
            ->addColumn('grade', fn ($r) => $r->grade ?? '-')
            ->addColumn('received_date', fn ($r) => isset($r->received_date) ? Carbon::parse($r->received_date)->format('d/m/Y') : '-')
            ->with('summary', ['items' => (int) $sum->items, 'kg' => WhStock::num($sum->kg), 'amount' => number_format((float) $sum->amount, 2)])
            ->make(true);
    }

    public function balanceExcel(Request $request)
    {
        $level = $this->level($request);
        $rows = $this->balanceOrder($this->balanceQuery($request), $level)->get();

        $cols = [['รหัส', fn ($r) => (string) $r->code], ['ชื่อ', fn ($r) => (string) $r->name], ['ประเภท', fn ($r) => WhItem::TYPES[$r->item_type] ?? $r->item_type]];
        if ($level !== 'item') {
            $cols[] = ['คลัง', fn ($r) => (string) $r->wh_code];
        }
        if ($level === 'lot') {
            $cols[] = ['จุดเก็บ', fn ($r) => (string) $r->loc_code];
            $cols[] = ['Lot', fn ($r) => (string) $r->lot_no];
            $cols[] = ['เกรด', fn ($r) => (string) $r->grade];
            $cols[] = ['วันที่รับ', fn ($r) => Carbon::parse($r->received_date)->format('d/m/Y')];
        }
        array_push($cols,
            ['คงเหลือ', fn ($r) => (float) $r->qty, '#,##0.###'],
            ['หน่วย', fn ($r) => (string) $r->unit_name]);
        if ($this->showsReserved($request)) {
            array_push($cols, ['จอง', fn ($r) => (float) $r->reserved, '#,##0.###'], ['พร้อมใช้', fn ($r) => (float) $r->ready, '#,##0.###']);
        }
        array_push($cols,
            ['ถุง + เศษ', fn ($r) => $r->bag_weight > 0 ? WhStock::bagLoose($r->bags, $r->loose) : ''],
            ['ต้นทุนเฉลี่ย', fn ($r) => $r->avg_cost === null ? null : (float) $r->avg_cost, '#,##0.00'],
            ['มูลค่า', fn ($r) => (float) $r->amount, '#,##0.00']);
        if ($level === 'item') {
            $cols[] = ['จุดเตือน', fn ($r) => $r->min_stock === null ? null : (float) $r->min_stock, '#,##0.###'];
        }

        return $this->excel('ยอดคงเหลือ', 'ยอดคงเหลือ — ' . self::LEVELS[$level], 'ณ วันที่ ' . now()->format('d/m/Y H:i'), $cols, $rows, 'stock-balance');
    }

    // ───────────────────────────── Stock Card ─────────────────────────────

    public function card(Request $request)
    {
        // เปิดจากหน้ายอดคงเหลือพร้อมสินค้า
        $item = $request->item ? WhItem::find((int) $request->item) : null;

        return view('warehouse.stock.card', [
            'page' => WarehouseController::PAGES['stock-card'], 'item' => $item,
            'warehouses' => WhWarehouse::orderBy('sort')->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => $w->code . ' - ' . $w->name]),
        ]);
    }

    /** @return array|string ข้อมูลการ์ด หรือข้อความผิดพลาด */
    private function cardData(Request $r)
    {
        $item = WhItem::with('unit')->find((int) $r->item_id);
        if (!$item) {
            return 'กรุณาเลือกสินค้า';
        }
        $from = WhReceiveOtherController::ymd($r->date_from);
        $to = WhReceiveOtherController::ymd($r->date_to);
        if (!$from || !$to || $from > $to) {
            return 'ช่วงวันที่ไม่ถูกต้อง';
        }

        $base = DB::table('tb_wh_movement as m')->join('tb_wh_lot as l', 'l.id', '=', 'm.lot_id')->where('m.item_id', $item->id)
            ->when((int) $r->warehouse_id, fn ($q, $v) => $q->where('m.warehouse_id', $v))
            ->when(trim((string) $r->lot_no), fn ($q, $v) => $q->where('l.lot_no', $v));

        $open = (clone $base)->where('m.move_date', '<', $from)->selectRaw('IFNULL(SUM(m.qty), 0) qty, IFNULL(SUM(m.amount), 0) amount')->first();
        $rows = (clone $base)->whereBetween('m.move_date', [$from, $to])
            ->join('tb_wh_doc as d', 'd.id', '=', 'm.doc_id')
            ->leftJoin('tb_wh_doc_line as n', 'n.id', '=', 'm.doc_line_id')
            ->leftJoin('tb_wh_movement_type as t', 't.code', '=', 'm.movement_code')
            ->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'm.warehouse_id')
            ->leftJoin('tb_wh_location as c', 'c.id', '=', 'm.location_id')
            ->orderBy('m.move_date')->orderBy('m.id')->limit(self::CARD_LIMIT + 1)
            ->get(['m.*', 'd.doc_no', DB::raw('COALESCE(n.ref_no, d.ref_no) as ref_no'), 'd.created_by_name', 'd.void_by_name', 't.name as type_name', 'l.lot_no', 'l.grade', 'w.code as wh_code', 'c.code as loc_code']);
        if ($rows->count() > self::CARD_LIMIT) {
            return 'มีรายการเกิน ' . number_format(self::CARD_LIMIT) . ' แถว กรุณาเลือกช่วงวันที่ให้แคบลง';
        }

        $qty = (float) $open->qty;
        $amount = (float) $open->amount;
        $in = $out = 0.0;
        foreach ($rows as $m) {
            $qty = round($qty + (float) $m->qty, 3);
            $amount = round($amount + (float) $m->amount, 4);
            $m->balance = $qty;
            $m->balance_amount = $amount;
            $m->label = ($m->is_void === 'Y' ? 'ยกเลิก: ' : '') . ($m->type_name ?? $m->movement_code);
            $m->by = $m->is_void === 'Y' ? $m->void_by_name : $m->created_by_name;
            $m->qty > 0 ? $in += (float) $m->qty : $out -= (float) $m->qty;
        }

        return compact('item', 'from', 'to', 'rows', 'qty', 'amount', 'in', 'out') + ['open' => $open];
    }

    public function cardTable(Request $request)
    {
        $d = $this->cardData($request);

        return response()->json(is_string($d)
            ? ['status' => 422, 'message' => $d]
            : ['status' => 200, 'data' => view('warehouse.stock.card-table', $d)->render()]);
    }

    public function cardExcel(Request $request)
    {
        $d = $this->cardData($request);
        abort_if(is_string($d), 422, is_string($d) ? $d : '');

        $rows = collect([(object) ['move_date' => null, 'label' => 'ยอดยกมา', 'balance' => (float) $d['open']->qty, 'balance_amount' => (float) $d['open']->amount]])->concat($d['rows']);
        $sub = $d['item']->code . ' ' . $d['item']->name . ' · ' . Carbon::parse($d['from'])->format('d/m/Y') . ' - ' . Carbon::parse($d['to'])->format('d/m/Y') . ' · หน่วย ' . $d['item']->unit?->name;
        if ((int) $request->warehouse_id) {
            $sub .= ' · คลัง ' . WhWarehouse::where('id', (int) $request->warehouse_id)->value('code');
        }
        if (trim((string) $request->lot_no)) {
            $sub .= ' · Lot ' . trim((string) $request->lot_no);
        }

        return $this->excel('Stock Card', 'ความเคลื่อนไหวสินค้า (Stock Card)', $sub, [
            ['วันที่', fn ($r) => $r->move_date ? Carbon::parse($r->move_date)->format('d/m/Y') : ''],
            ['เลขที่เอกสาร', fn ($r) => $r->doc_no ?? ''], ['รายการ', fn ($r) => $r->label], ['อ้างอิง', fn ($r) => $r->ref_no ?? ''],
            ['Lot', fn ($r) => $r->lot_no ?? ''], ['เกรด', fn ($r) => $r->grade ?? ''], ['คลัง', fn ($r) => $r->wh_code ?? ''], ['จุดเก็บ', fn ($r) => $r->loc_code ?? ''],
            ['รับ', fn ($r) => ($r->qty ?? 0) > 0 ? (float) $r->qty : null, '#,##0.###'],
            ['จ่าย', fn ($r) => ($r->qty ?? 0) < 0 ? -(float) $r->qty : null, '#,##0.###'],
            ['คงเหลือ', fn ($r) => $r->balance, '#,##0.###'],
            ['ต้นทุน/หน่วย', fn ($r) => isset($r->unit_cost) ? (float) $r->unit_cost : null, '#,##0.00'],
            ['มูลค่าคงเหลือ', fn ($r) => $r->balance_amount, '#,##0.00'],
            ['ผู้ทำรายการ', fn ($r) => $r->by ?? ''],
        ], $rows, 'stock-card');
    }

    /** $cols = [[หัวคอลัมน์, fn แถว → ค่า, รูปแบบตัวเลข (มี = ตัวเลข / ไม่มี = ข้อความ)]] */
    public static function excel(string $sheetName, string $title, string $sub, array $cols, $rows, string $file)
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle($sheetName);
        $last = Coordinate::stringFromColumnIndex(count($cols));
        $ws->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
        $ws->setCellValueExplicit('A2', $sub, DataType::TYPE_STRING);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        foreach ($cols as $c => $col) {
            $ws->setCellValue(Coordinate::stringFromColumnIndex($c + 1) . '4', $col[0]);
        }
        $ws->getStyle("A4:{$last}4")->getFont()->setBold(true);
        $ws->getStyle("A4:{$last}4")->getFill()->setFillType('solid')->getStartColor()->setRGB('E8E8EC');

        $n = 4;
        foreach ($rows as $row) {
            $n++;
            foreach ($cols as $c => $col) {
                $value = $col[1]($row);
                if ($value === null || $value === '') {
                    continue;
                }
                // รหัสตัวเลขล้วนต้องเป็นข้อความ ไม่งั้น Excel ตัดศูนย์/จุดทศนิยมทิ้ง
                $ws->setCellValueExplicit(Coordinate::stringFromColumnIndex($c + 1) . $n, $value, isset($col[2]) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }
        foreach ($cols as $c => $col) {
            $L = Coordinate::stringFromColumnIndex($c + 1);
            if (isset($col[2])) {
                $ws->getStyle("{$L}5:{$L}" . max($n, 5))->getNumberFormat()->setFormatCode($col[2]);
            }
            $c === 1 && $sheetName === 'ยอดคงเหลือ' ? $ws->getColumnDimension($L)->setWidth(40) : $ws->getColumnDimension($L)->setWidth(16);
        }
        $ws->freezePane('A5');

        return response()->streamDownload(fn () => (new Xls($book))->save('php://output'),
            $file . '-' . now()->format('Ymd-His') . '.xls', ['Content-Type' => 'application/vnd.ms-excel']);
    }
}
