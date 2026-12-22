<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Services\AccessControl;
use App\Services\WhPeriod;
use App\Services\WhStockException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** ย้าย / ตรวจนับ / ปรับปรุง → ปิดงวดสต๊อก (22/12/2569) — ปิดได้ทุกคนที่เข้าเมนูนี้ · เปิดคืนได้เฉพาะ admin / ITAdmin */
class WhPeriodController extends Controller
{
    public function index()
    {
        return view('warehouse.period.index', ['page' => WarehouseController::PAGES['period-close'], 'months' => WhPeriod::months(), 'canReopen' => AccessControl::isSuperUser(), 'waitFg' => $this->waitingFg()]);
    }

    /** แถวเข้าคลังในแผนผลิตที่ยังไม่ได้รับเข้า ต่อเดือน (เตือนก่อนปิด ไม่บล็อก) */
    private function waitingFg(): array
    {
        return DB::table('tb_planning_warehouse as p')->leftJoin('tb_wh_fg_receipt as r', 'r.planning_warehouse_id', '=', 'p.id')->whereNull('r.planning_warehouse_id')
            ->whereNotNull('p.warehouse_datetime')->where('p.weight_warehouse', '>', 0)
            ->groupByRaw("DATE_FORMAT(p.warehouse_datetime, '%Y-%m')")->selectRaw("DATE_FORMAT(p.warehouse_datetime, '%Y-%m') p, COUNT(*) n")->pluck('n', 'p')->all();
    }

    private static function period(Request $request): string
    {
        $p = (string) $request->period;
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p), 422, 'งวดไม่ถูกต้อง');

        return $p;
    }

    public function detail(Request $request)
    {
        $p = self::period($request);

        return response()->json(['title' => 'งวด ' . WhPeriod::label($p), 'data' => view('warehouse.period.detail', ['rows' => WhPeriod::detail($p)])->render()]);
    }

    public function excel(Request $request)
    {
        $p = self::period($request);
        $cols = [['รหัส', fn ($r) => (string) $r->code], ['ชื่อ', fn ($r) => (string) $r->name], ['หน่วย', fn ($r) => (string) $r->unit]];
        foreach (['open' => 'ยกมา', 'in' => 'รับ', 'out' => 'จ่าย', 'close' => 'คงเหลือ'] as $k => $t) {
            $cols[] = [$t, fn ($r) => (float) $r->{$k . '_qty'}, '#,##0.###'];
            $cols[] = ['มูลค่า' . $t, fn ($r) => (float) $r->{$k . '_amount'}, '#,##0.00'];
        }

        return WhStockReportController::excel('ปิดงวด', 'สรุปสต๊อกประจำงวด ' . WhPeriod::label($p), 'พิมพ์เมื่อ ' . now()->format('d/m/Y H:i'), $cols, WhPeriod::detail($p), 'stock-period-' . $p);
    }

    public function close(Request $request)
    {
        return $this->run(fn () => WhPeriod::close(self::period($request)), 'ปิดงวดแล้ว');
    }

    public function reopen(Request $request)
    {
        if (!AccessControl::isSuperUser()) {
            return response()->json(['status' => 403, 'message' => 'เปิดงวดคืนได้เฉพาะ admin / ITAdmin'], 403);
        }
        $reason = trim((string) $request->reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return response()->json(['status' => 422, 'message' => 'กรุณาระบุเหตุผล (ไม่เกิน 255 ตัวอักษร)']);
        }

        return $this->run(fn () => WhPeriod::reopen(self::period($request), $reason), 'เปิดงวดคืนแล้ว');
    }

    private function run(callable $do, string $done)
    {
        try {
            $do();
        } catch (WhStockException $e) {
            return response()->json(['status' => 422, 'message' => $e->getMessage()]);
        }

        return response()->json(['status' => 200, 'message' => $done]);
    }
}
