<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Models\WhItem;
use App\Models\WhWarehouse;
use App\Services\WhCount;
use App\Services\WhStockException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Yajra\DataTables\Facades\DataTables;

/** ย้าย / ตรวจนับ / ปรับปรุง → ตรวจนับสต๊อก (22/12/2569) — สร้างใบ → พิมพ์ไปนับ → ใส่ยอด → สรุปผลส่งไปขอปรับปรุงยอด */
class WhCountController extends Controller
{
    public function index()
    {
        return view('warehouse.count.index', [
            'page' => WarehouseController::PAGES['count'], 'warehouses' => WhWarehouse::activeOptions(), 'locations' => WhLookupController::activeLocations(), 'types' => WhItem::TYPES,
        ]);
    }

    private function query()
    {
        return DB::table('tb_wh_count as c')->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'c.warehouse_id')->leftJoin('tb_wh_location as l', 'l.id', '=', 'c.location_id')
            ->leftJoin('tb_wh_adjust as a', 'a.id', '=', 'c.adjust_id')
            ->select('c.*', 'w.code as wh', 'w.name as wh_name', 'l.code as loc', 'a.adjust_no', 'a.status as adjust_status');
    }

    public static function scope(object $c): string
    {
        return $c->wh . ' ' . $c->wh_name . ($c->location_id === null ? '' : ' / ' . ($c->loc ?? 'ไม่ระบุจุดเก็บ')) . ($c->item_type ? ' · ' . (WhItem::TYPES[$c->item_type] ?? $c->item_type) : '');
    }

    public function datatable(Request $request)
    {
        $q = $this->query()->selectRaw('(SELECT COUNT(*) FROM tb_wh_count_line n WHERE n.count_id = c.id) line_count, (SELECT COUNT(n.counted_qty) FROM tb_wh_count_line n WHERE n.count_id = c.id) counted');
        if (isset(WhCount::STATUSES[$request->status])) {
            $q->where('c.status', $request->status);
        }
        if ($s = trim((string) $request->search)) {
            $like = '%' . addcslashes($s, '\\%_') . '%';
            $q->where(fn ($w) => $w->where('c.count_no', 'like', $like)->orWhere('w.code', 'like', $like)->orWhere('c.remark', 'like', $like));
        }
        if (empty($request->order)) {
            $q->orderByDesc('c.id');
        }

        return DataTables::of($q)
            ->editColumn('count_date', fn ($r) => Carbon::parse($r->count_date)->format('d/m/Y'))
            ->addColumn('scope', fn ($r) => self::scope($r))
            ->addColumn('progress', fn ($r) => $r->counted . ' / ' . $r->line_count)
            ->addColumn('status_label', fn ($r) => '<span class="badge bg-label-' . WhCount::STATUSES[$r->status][1] . '">' . WhCount::STATUSES[$r->status][0] . '</span>')
            ->addColumn('url', fn ($r) => route('warehouse.count.sheet', ['id' => $r->id]))
            ->rawColumns(['status_label'])->removeColumn('request_key')->make(true);
    }

    private function lines(int $id)
    {
        return DB::table('tb_wh_count_line as n')->join('tb_wh_item as i', 'i.id', '=', 'n.item_id')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->leftJoin('tb_wh_location as l', 'l.id', '=', 'n.location_id')->where('n.count_id', $id)
            ->orderByRaw('n.location_id = 0')->orderBy('l.code')->orderBy('i.code')->orderBy('n.id')
            ->get(['n.*', 'i.code', 'i.name', 'u.name as unit', 'u.decimals', 'l.code as loc']);
    }

    /** หน้าใส่ยอดนับ / ดูผล */
    public function sheet(Request $request)
    {
        $c = $this->query()->where('c.id', (int) $request->id)->first();
        abort_if(!$c, 404);

        return view('warehouse.count.sheet', ['page' => WarehouseController::PAGES['count'], 'c' => $c, 'scope' => self::scope($c), 'lines' => $this->lines($c->id), 'locations' => WhLookupController::activeLocations()[$c->warehouse_id] ?? []]);
    }

    /** ใบนับ A4 — ไม่พิมพ์ยอดระบบ เพื่อให้นับจริง */
    public function pdf(Request $request)
    {
        $c = $this->query()->where('c.id', (int) $request->id)->first();
        abort_if(!$c, 404);
        ini_set('pcre.backtrack_limit', '10000000');
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 14]);
        $pdf->autoScriptToLang = true;
        $pdf->autoLangToFont = true;
        $pdf->SetTitle('ใบตรวจนับ ' . $c->count_no);
        $pdf->SetHTMLFooter('<div style="text-align:right;font-size:9px">' . e($c->count_no) . ' · {PAGENO}/{nbpg}</div>');
        $pdf->WriteHTML(view('warehouse.count.pdf', ['c' => $c, 'scope' => self::scope($c), 'lines' => $this->lines($c->id)])->render());

        return response($pdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $c->count_no . '.pdf"']);
    }

    private function run(callable $do, string $done)
    {
        try {
            $r = $do();
        } catch (WhStockException $e) {
            return response()->json(['status' => 422, 'message' => $e->getMessage()]);
        }

        return response()->json((is_array($r) ? $r : []) + ['status' => 200, 'message' => $done]);
    }

    public function store(Request $request)
    {
        $fail = fn ($m) => response()->json(['status' => 422, 'message' => $m]);
        $wh = (int) $request->warehouse_id;
        if (!WhWarehouse::where('id', $wh)->where('is_active', 'Y')->exists()) {
            return $fail('กรุณาเลือกคลัง');
        }
        $loc = (string) $request->location_id === '' ? null : (int) $request->location_id;
        if ($loc && !DB::table('tb_wh_location')->where('id', $loc)->where('warehouse_id', $wh)->exists()) {
            return $fail('จุดเก็บไม่อยู่ในคลังที่เลือก');
        }
        $remark = trim((string) $request->remark);
        if (mb_strlen($remark) > 255) {
            return $fail('หมายเหตุยาวได้ไม่เกิน 255 ตัวอักษร');
        }
        $key = mb_substr((string) $request->request_key, 0, 40) ?: null;
        $id = $key ? DB::table('tb_wh_count')->where('request_key', $key)->value('id') : null;

        return $this->run(fn () => ['url' => route('warehouse.count.sheet', ['id' => $id ?? WhCount::create([
            'warehouse_id' => $wh, 'location_id' => $loc, 'item_type' => isset(WhItem::TYPES[$request->item_type]) ? $request->item_type : null, 'remark' => $remark ?: null, 'request_key' => $key,
        ])->id])], 'สร้างใบตรวจนับแล้ว');
    }

    /** ตรวจยอดนับ: '' = ยังไม่นับ → null · @return array [ค่า, ข้อความผิดพลาด] */
    private static function qty($v, int $decimals): array
    {
        $v = str_replace(',', '', trim((string) $v));
        if ($v === '') {
            return [null, null];
        }
        if (!is_numeric($v) || $v < 0 || $v > 99999999999) {
            return [null, 'ยอดนับไม่ถูกต้อง'];
        }

        return abs(round((float) $v, $decimals) - (float) $v) > 1e-7 ? [null, "ใส่ทศนิยมได้ {$decimals} ตำแหน่ง"] : [(float) $v, null];
    }

    public function save(Request $request)
    {
        $rows = json_decode((string) $request->lines, true);
        $src = $this->lines((int) $request->id)->keyBy('id');
        $qty = [];
        foreach (is_array($rows) ? $rows : [] as $line => $v) {
            if (!isset($src[$line])) {
                return response()->json(['status' => 422, 'message' => 'ไม่พบรายการในใบนี้ กรุณาโหลดหน้าใหม่']);
            }
            [$qty[$line], $error] = self::qty($v, (int) $src[$line]->decimals);
            if ($error) {
                return response()->json(['status' => 422, 'message' => $src[$line]->code . ': ' . $error, 'line' => $line]);
            }
        }

        return $this->run(fn () => WhCount::save((int) $request->id, $qty), 'บันทึกยอดนับแล้ว');
    }

    public function extra(Request $request)
    {
        $fail = fn ($m) => response()->json(['status' => 422, 'message' => $m]);
        $item = WhItem::with('unit')->find((int) $request->item_id);
        if (!$item) {
            return $fail('กรุณาเลือกสินค้า');
        }
        [$lot, $grade] = [trim((string) $request->lot_no), trim((string) $request->grade)];
        if (mb_strlen($lot) > 50 || mb_strlen($grade) > 20) {
            return $fail('Lot ยาวได้ 50 ตัว เกรดยาวได้ 20 ตัว');
        }
        [$q, $error] = self::qty($request->qty, (int) $item->unit?->decimals);
        if ($error || !$q) {
            return $fail($error ?? 'ยอดนับต้องมากกว่า 0');
        }
        $loc = (int) $request->location_id;
        $wh = DB::table('tb_wh_count')->where('id', (int) $request->id)->value('warehouse_id');
        if ($loc && !DB::table('tb_wh_location')->where('id', $loc)->where('warehouse_id', $wh)->exists()) {
            return $fail('จุดเก็บไม่อยู่ในคลังของใบนี้');
        }

        return $this->run(fn () => WhCount::addExtra((int) $request->id, ['item_id' => $item->id, 'lot_no' => $lot ?: null, 'grade' => $grade ?: null, 'location_id' => $loc, 'counted_qty' => $q]), 'เพิ่มรายการแล้ว');
    }

    public function extraDelete(Request $request)
    {
        return $this->run(fn () => WhCount::removeExtra((int) $request->id, (int) $request->line), 'ลบรายการแล้ว');
    }

    public function finish(Request $request)
    {
        $base = in_array($request->base, ['snapshot', 'current'], true) ? $request->base : null;
        $res = $this->run(fn () => WhCount::finish((int) $request->id, $base), '');
        $d = $res->getData(true);
        if ($d['status'] == 200 && !isset($d['moved'])) {
            $d['message'] = $d['adjust_no'] ? 'สรุปผลแล้ว ส่งขอปรับปรุงยอดเลขที่ ' . $d['adjust_no'] : 'สรุปผลแล้ว ยอดตรงทุกรายการ';
        }

        return response()->json($d);
    }

    public function cancel(Request $request)
    {
        return $this->run(fn () => WhCount::cancel((int) $request->id), 'ยกเลิกใบตรวจนับแล้ว');
    }
}
