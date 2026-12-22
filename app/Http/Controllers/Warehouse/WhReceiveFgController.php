<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\WarehouseController;
use App\Models\PlanningWarehouse;
use App\Models\WhDoc;
use App\Models\WhItem;
use App\Models\WhUnit;
use App\Models\WhWarehouse;
use App\Services\AccessControl;
use App\Services\WhItemSource;
use App\Services\WhStock;
use App\Services\WhStockException;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;

/**
 * รับเข้าคลัง → รับสินค้าสำเร็จรูปจากการผลิต (22/12/2569)
 * ที่มา = การ์ด "การเข้าคลัง" ของแผนการผลิต (tb_planning_warehouse) 1 แถว = 1 รายการรับ
 *   รหัส / Lot / เกรด / น้ำหนัก ยึดตามแผน แก้ที่หน้านี้ไม่ได้ (ผิดให้แก้ในแผนก่อนรับ)
 *   รับแล้วแถวในแผนถูกล็อก (PlanningWarehouse::mergeRows) จนกว่าจะยกเลิกเอกสาร
 *   "ไม่ต้องรับ" = แถวที่นับรวมในยอดยกมาแล้ว — กันรับซ้ำซ้อนตอนเริ่มระบบ
 */
class WhReceiveFgController extends WhDocController
{
    private const MAX_LINES = 200;

    protected function docGroup(): string
    {
        return 'RF';
    }

    public function index()
    {
        return view('warehouse.receive-fg.index', [
            'page'       => WarehouseController::PAGES['receive-fg'],
            'labels'     => $this->labels(),
            'warehouses' => WhWarehouse::activeOptions(),
            'locations'  => WhLookupController::activeLocations(),
            'depts'      => $this->sourceQuery()->distinct()->selectRaw($this->deptSql() . ' as dept')->pluck('dept')->filter()->sort()->values(),
        ]);
    }

    private function deptSql(): string
    {
        return "COALESCE(NULLIF(p.company, ''), h.company)";
    }

    private function sourceQuery(): Builder
    {
        return DB::table('tb_planning_warehouse as s')
            ->join('tb_planning as p', 'p.id', '=', 's.planning_id')
            ->leftJoin('tb_planning_header as h', 'h.id', '=', 'p.planning_header_id')
            ->leftJoin('tb_wh_fg_receipt as k', 'k.planning_warehouse_id', '=', 's.id');
    }

    /** ตารางแถวเข้าคลังในแผน — view = pending (รอรับ) / skipped (ไม่ต้องรับ) */
    public function pending(Request $request)
    {
        $q = $this->sourceQuery()
            ->leftJoin('tb_wh_item as i', 'i.code', '=', DB::raw('TRIM(p.itemno)'))
            ->select('s.id', 's.warehouse_datetime', 's.weight_warehouse', 's.warehouse_grade', 's.warehouse_remark',
                'p.itemno', 'p.lot', 'p.red_bill_code', 'h.orderno', 'k.reason', 'k.by_name', 'i.id as item_id')
            ->selectRaw($this->deptSql() . ' as dept');

        $request->view === 'skipped' ? $q->where('k.status', 'skipped') : $q->whereNull('k.planning_warehouse_id');

        if ($s = trim((string) $request->search)) {
            $like = '%' . addcslashes($s, '\\%_') . '%';
            $q->where(fn ($w) => $w->where('p.itemno', 'like', $like)->orWhere('p.lot', 'like', $like)
                ->orWhere('p.red_bill_code', 'like', $like)->orWhere('h.orderno', 'like', $like));
        }
        if ($request->dept) {
            $q->whereRaw($this->deptSql() . ' = ?', [$request->dept]);
        }
        if ($from = self::ymd($request->date_from)) {
            $q->where('s.warehouse_datetime', '>=', $from);
        }
        if ($to = self::ymd($request->date_to)) {
            $q->where('s.warehouse_datetime', '<=', $to . ' 23:59:59');
        }
        $kg = (float) (clone $q)->sum('s.weight_warehouse');
        if (empty($request->order)) {
            $q->orderBy('s.warehouse_datetime')->orderBy('s.id');
        }

        return DataTables::of($q)
            ->addColumn('ready', fn ($r) => (float) $r->weight_warehouse > 0 && trim((string) $r->itemno) !== '')
            ->editColumn('warehouse_datetime', fn ($r) => $r->warehouse_datetime ? Carbon::parse($r->warehouse_datetime)->format('d/m/Y H:i') : '-')
            ->editColumn('weight_warehouse', fn ($r) => $r->weight_warehouse === null ? '-' : WhStock::num($r->weight_warehouse))
            ->with('total_kg', WhStock::num($kg))
            ->make(true);
    }

    private static function ids($v): array
    {
        return array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : explode(',', (string) $v)), fn ($i) => $i > 0)));
    }

    /** แถวที่ยังรอรับของ id ที่เลือก (เรียงตามเวลาเข้าคลัง) */
    private function sourceRows(array $ids)
    {
        return $this->sourceQuery()->whereIn('s.id', $ids)->whereNull('k.planning_warehouse_id')
            ->orderBy('s.warehouse_datetime')->orderBy('s.id')
            ->get(['s.id', 's.weight_warehouse', 's.warehouse_grade', 's.warehouse_remark', 'p.itemno', 'p.lot', 'p.red_bill_code', 'h.plan_type']);
    }

    /** ข้อมูลตั้งต้นของฟอร์มรับเข้า ตามแถวที่เลือก */
    public function prepare(Request $request)
    {
        $ids = self::ids($request->ids);
        if (!$ids || count($ids) > self::MAX_LINES) {
            return response()->json(['status' => 422, 'message' => 'เลือกได้ครั้งละ 1 - ' . self::MAX_LINES . ' รายการ']);
        }
        $rows = $this->sourceRows($ids);
        if ($rows->count() !== count($ids)) {
            return response()->json(['status' => 422, 'message' => 'บางรายการถูกรับเข้าหรือถูกลบไปแล้ว กรุณาโหลดตารางใหม่', 'reload' => true]);
        }

        $items = WhItem::whereIn('code', $rows->map(fn ($r) => trim((string) $r->itemno)))->get()->keyBy(fn ($i) => mb_strtoupper($i->code));
        $cache = [];

        return response()->json(['status' => 200, 'lines' => $rows->map(function ($r) use ($items, &$cache) {
            $code = trim((string) $r->itemno);
            $k = mb_strtoupper($code);
            $item = $items[$k] ?? null;
            $legacy = $cache['#' . $k] ??= WhItemSource::lookup($code);
            $std = $item ? $item->bag_weight : $legacy['bag_weight'];

            return [
                'id' => $r->id, 'code' => $code, 'name' => $item->name ?? $legacy['name'], 'lot' => $r->lot, 'grade' => $r->warehouse_grade,
                'ref' => $r->red_bill_code, 'remark' => $r->warehouse_remark, 'qty' => round((float) $r->weight_warehouse, 3),
                'bag_weight' => self::bagWeight($r->warehouse_remark, (float) $r->weight_warehouse) ?? ($std === null ? null : (float) $std),
                'cost' => $legacy['cost'], 'is_new' => !$item, 'warehouse_id' => $item?->warehouse_id,
            ];
        })]);
    }

    /** น้ำหนักต่อถุงจากหมายเหตุหน้างาน เช่น "201X25" (ถุง x กก.) — ใช้เฉพาะเมื่อคูณแล้วตรงกับน้ำหนักจริง */
    public static function bagWeight(?string $remark, float $kg): ?float
    {
        if (!preg_match('/^\s*(\d+)\s*[xX×*]\s*(\d+(?:\.\d+)?)\s*$/u', (string) $remark, $m)) {
            return null;
        }

        return (float) $m[2] > 0 && abs((int) $m[1] * (float) $m[2] - $kg) < 0.001 ? (float) $m[2] : null;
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
        $posted = json_decode((string) $request->lines, true);
        if (!is_array($posted) || !$posted || count($posted) > self::MAX_LINES) {
            return $fail('เลือกได้ครั้งละ 1 - ' . self::MAX_LINES . ' รายการ');
        }

        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        $locations = DB::table('tb_wh_location')->where('is_active', 'Y')->pluck('warehouse_id', 'id');
        $input = [];
        foreach (array_values($posted) as $n => $r) {
            $num = fn ($k) => str_replace(',', '', trim((string) ($r[$k] ?? '')));
            [$cost, $bag, $wh, $loc] = [$num('unit_cost'), $num('bag_weight'), (int) ($r['warehouse_id'] ?? 0), (int) ($r['location_id'] ?? 0)];
            $error = match (true) {
                !isset($warehouses[$wh]) => 'กรุณาเลือกคลัง',
                $loc && (int) ($locations[$loc] ?? 0) !== $wh => 'จุดเก็บไม่อยู่ในคลังที่เลือก',
                !is_numeric($cost) || $cost < 0 || $cost > 9999999999 => 'กรุณากรอกต้นทุนต่อหน่วย (ไม่มีต้นทุนให้ใส่ 0)',
                $bag !== '' && (!is_numeric($bag) || $bag <= 0 || $bag > 99999999) => 'น้ำหนักต่อถุงต้องมากกว่า 0',
                default => null,
            };
            if ($error) {
                return $fail('รายการที่ ' . ($n + 1) . ': ' . $error, $n);
            }
            $input[(int) ($r['id'] ?? 0)] = ['n' => $n, 'qty' => (float) $num('qty'), 'cost' => (float) $cost, 'bag' => $bag === '' ? null : (float) $bag, 'wh' => $wh, 'loc' => $loc];
        }

        $key = mb_substr((string) $request->request_key, 0, 40) ?: null;
        try {
            $doc = DB::transaction(function () use ($input, $date, $remark, $key) {
                // ล็อกแถวในแผนก่อน — ฟอร์มแผนที่บันทึกพร้อมกันต้องรอ (mergeRows ล็อกแถวชุดเดียวกัน)
                PlanningWarehouse::whereIn('id', array_keys($input))->orderBy('id')->lockForUpdate()->get(['id']);
                $rows = $this->sourceRows(array_keys($input));
                if ($rows->count() !== count($input)) {
                    throw new WhStockException('บางรายการถูกรับเข้าหรือถูกลบไปแล้ว กรุณาโหลดตารางใหม่');
                }

                $lines = [];
                foreach ($rows as $r) {
                    $in = $input[$r->id];
                    $qty = round((float) $r->weight_warehouse, 3);
                    if ($qty <= 0) {
                        throw new WhStockException($r->itemno . ' ยังไม่มีน้ำหนักเข้าคลังในแผนผลิต');
                    }
                    if (abs($qty - $in['qty']) > 0.0005) {
                        throw new WhStockException($r->itemno . ' Lot ' . $r->lot . ' น้ำหนักในแผนถูกแก้เป็น ' . WhStock::num($qty) . ' กก. กรุณาเปิดฟอร์มรับเข้าใหม่');
                    }
                    $lines[$in['n']] = [
                        'item_id' => $this->itemId(trim((string) $r->itemno), (string) $r->plan_type), 'lot_no' => mb_substr(trim((string) $r->lot), 0, 50) ?: null,
                        'grade' => $r->warehouse_grade ?: null, 'ref_no' => mb_substr((string) $r->red_bill_code, 0, 50) ?: null,
                        'warehouse_id' => $in['wh'], 'location_id' => $in['loc'], 'qty' => $qty, 'bag_weight' => $in['bag'], 'unit_cost' => $in['cost'],
                        'remark' => mb_substr((string) $r->warehouse_remark, 0, 255) ?: null, 'planning_warehouse_id' => $r->id,
                    ];
                }
                ksort($lines);

                return WhStock::receive(['doc_group' => $this->docGroup(), 'movement_code' => 'RCV_FG', 'doc_date' => $date,
                    'ref_no' => null, 'remark' => $remark ?: null, 'request_key' => $key], $lines);
            }, 3);
        } catch (WhStockException $e) {
            // กดบันทึกซ้ำ: ใบแรกรับไปแล้ว แถวจึงไม่รอรับอีก
            if ($key && ($doc = WhDoc::where('request_key', $key)->first())) {
                return response()->json(['status' => 200, 'message' => 'บันทึกแล้ว เลขที่ ' . $doc->doc_no]);
            }

            return $fail($e->getMessage());
        } catch (QueryException $e) {
            if ($key && ($doc = WhDoc::where('request_key', $key)->first())) {
                return response()->json(['status' => 200, 'message' => 'บันทึกแล้ว เลขที่ ' . $doc->doc_no]);
            }
            throw $e;
        }

        return response()->json(['status' => 200, 'message' => 'รับเข้าเรียบร้อย เลขที่ ' . $doc->doc_no]);
    }

    /** id ในทะเบียนของรหัสจากแผน — ยังไม่มี = เพิ่มให้ (แผน Semi = กึ่งสำเร็จรูป นอกนั้น = สำเร็จรูป แก้ทีหลังได้) */
    private function itemId(string $code, string $planType): int
    {
        if ($code === '' || mb_strlen($code) > 50) {
            throw new WhStockException('แผนผลิตไม่มีรหัสสินค้า หรือรหัสยาวเกิน 50 ตัวอักษร');
        }
        $kgId = (int) WhUnit::where('code', 'KG')->value('id');
        $item = WhItem::where('code', $code)->first();
        if (!$item) {
            $legacy = WhItemSource::lookup($code);
            $userId = AccessControl::currentAccount()?->id;
            $item = WhItem::create([
                'code' => $code, 'name' => mb_substr($legacy['name'], 0, 255), 'item_type' => strtoupper($planType) === 'SEMI' ? 'SF' : 'FG',
                'unit_id' => $kgId, 'bag_weight' => $legacy['bag_weight'], 'source' => 'planning', 'is_active' => 'Y',
                'created_by' => $userId, 'updated_by' => $userId,
            ]);
        }
        if ($item->is_active !== 'Y') {
            throw new WhStockException($code . ' ถูกปิดใช้งานในทะเบียนสินค้า');
        }
        if ((int) $item->unit_id !== $kgId) {
            throw new WhStockException($code . ' ตั้งหน่วยหลักในทะเบียนไม่ใช่กิโลกรัม รับตามน้ำหนักจากแผนผลิตไม่ได้');
        }

        return $item->id;
    }

    /** ทำเครื่องหมาย "ไม่ต้องรับ" (skip = 1) หรือนำกลับมารอรับ (skip = 0) — ไม่มีผลกับสต๊อก */
    public function skip(Request $request)
    {
        $ids = self::ids($request->ids);
        if (!$ids) {
            return response()->json(['status' => 422, 'message' => 'ยังไม่ได้เลือกรายการ']);
        }

        if (!$request->boolean('skip')) {
            $n = DB::table('tb_wh_fg_receipt')->whereIn('planning_warehouse_id', $ids)->where('status', 'skipped')->delete();

            return response()->json(['status' => 200, 'message' => 'นำกลับมารอรับ ' . $n . ' รายการ']);
        }

        $reason = trim((string) $request->reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return response()->json(['status' => 422, 'message' => 'กรุณาระบุเหตุผล (ไม่เกิน 255 ตัวอักษร)']);
        }
        $by = WhStock::actor()['created_by_name'];
        $n = 0;
        foreach (array_chunk(DB::table('tb_planning_warehouse')->whereIn('id', $ids)->pluck('id')->all(), 500) as $chunk) {
            $n += DB::table('tb_wh_fg_receipt')->insertOrIgnore(array_map(fn ($id) => [
                'planning_warehouse_id' => $id, 'status' => 'skipped', 'reason' => $reason, 'by_name' => $by, 'created_at' => now(),
            ], $chunk));
        }

        return response()->json(['status' => 200, 'message' => 'ทำเครื่องหมายไม่ต้องรับ ' . $n . ' รายการ']);
    }
}
