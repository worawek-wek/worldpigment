<?php

namespace App\Http\Controllers;

use App\Models\Emp;
use App\Services\AccessControl;
use App\Services\MmttMigrationService;
use Illuminate\Http\Request;

/**
 * เมนู "ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก" (/system-migration, 07/12/2569)
 * หน้าเว็บของการย้ายงานค้างจาก mmtt → tb_planning (ตรรกะอยู่ที่ MmttMigrationService ตัวเดียวกับ artisan planning:import-mmtt)
 *
 * ตรวจ (dry-run) ได้ทุกคนที่เข้าเมนูได้ · ย้ายจริง / ย้อนกลับ = admin (ตาราง users) หรือพนักงานแผนก IT เท่านั้น
 */
class SystemMigrationController extends Controller
{
    public function __construct(private MmttMigrationService $svc)
    {
    }

    public function index()
    {
        return view('system-migration.index', [
            'page_url' => 'system-migration',
            'stats' => $this->svc->stats(),
            'groups' => MmttMigrationService::GROUPS,
            'can_run' => self::canRun(),
        ]);
    }

    public function stats()
    {
        return response()->json(['status' => 200, 'stats' => $this->svc->stats()]);
    }

    /** POST — ตรวจหรือย้ายจริง (execute=1) */
    public function migrate(Request $request)
    {
        $execute = $request->boolean('execute');
        if ($execute && !self::canRun()) return $this->denied();

        $groups = array_values(array_intersect((array) $request->input('groups', []), array_keys(MmttMigrationService::GROUPS)));
        if (!$groups) {
            return response()->json(['status' => 422, 'message' => 'กรุณาเลือกกลุ่มงานอย่างน้อย 1 กลุ่ม'], 422);
        }

        set_time_limit(600);
        try {
            $r = $execute ? $this->svc->migrate($groups) : $this->svc->analyze($groups);
        } catch (\Throwable $e) {
            return response()->json(['status' => 500, 'message' => 'ย้ายไม่สำเร็จ (ยกเลิกทั้งชุด): ' . $e->getMessage()], 500);
        }
        $report = $r['report'];

        return response()->json([
            'status' => 200,
            'execute' => $execute,
            'message' => $execute ? 'ย้ายแล้ว ' . $r['plannings'] . ' งาน / ' . $r['headers'] . ' header' : null,
            'summary' => collect($report)->groupBy(fn ($i) => $i['group'] . '|' . $i['action'])
                ->map(fn ($l, $k) => [
                    'group' => MmttMigrationService::GROUPS[explode('|', $k)[0]] ?? $k,
                    'action' => explode('|', $k)[1],
                    'count' => $l->count(),
                ])->values(),
            'unmatched_status' => $this->countBy($report, fn ($i) => $i['stu_now'] !== '' && !$i['planning_status'], 'stu_now'),
            'unmatched_pm' => $this->countBy($report, fn ($i) => $i['prod_method'] !== '' && !$i['prod_method_id'], 'prod_method'),
            'rows' => $report,
            'csv' => $this->svc->writeCsv($report, $execute ? 'execute' : 'dryrun'),
            'stats' => $this->svc->stats(),
        ]);
    }

    /** POST — วิธีล้าง (Remark3) ให้งานที่ย้ายไปแล้ว */
    public function prodMethod(Request $request)
    {
        $execute = $request->boolean('execute');
        if ($execute && !self::canRun()) return $this->denied();

        $r = $this->svc->prodMethods($execute);
        $report = $r['report'];

        return response()->json([
            'status' => 200,
            'execute' => $execute,
            'message' => $execute ? 'เพิ่มวิธีล้างแล้ว ' . $r['added'] . ' งาน' : null,
            'summary' => collect($report)->groupBy('action')->map(fn ($l, $a) => ['action' => $a, 'count' => $l->count()])->values(),
            'unmatched_pm' => $this->countBy($report, fn ($i) => !$i['prod_method_id'], 'prod_method'),
            'csv' => $this->svc->writeCsv($report, 'prodmethod-' . ($execute ? 'execute' : 'dryrun')),
            'stats' => $this->svc->stats(),
        ]);
    }

    /** POST — ย้อนกลับ (ลบงานที่ย้ายจาก mmtt ทั้งชุด) */
    public function rollback(Request $request)
    {
        $execute = $request->boolean('execute');
        if ($execute && !self::canRun()) return $this->denied();

        $r = $this->svc->rollback($execute);

        return response()->json([
            'status' => $r['ok'] ? 200 : 422,
            'ok' => $r['ok'],
            'execute' => $execute,
            'message' => $r['message'],
            'counts' => $r['counts'],
            'stats' => $this->svc->stats(),
        ], $r['ok'] ? 200 : 422);
    }

    /** GET — ดาวน์โหลด CSV ผลการตรวจ/ย้าย */
    public function csv(string $file)
    {
        abort_unless(preg_match('/^[a-z-]+-\d{8}-\d{6}\.csv$/', $file), 404);
        $path = MmttMigrationService::csvDir() . '/' . $file;
        abort_unless(is_file($path), 404);

        return response()->download($path);
    }

    /** ย้ายจริง / ย้อนกลับ ได้เฉพาะ admin (ตาราง users) หรือพนักงานแผนก IT */
    public static function canRun(): bool
    {
        if (AccessControl::isSuperUser()) return true;
        $account = AccessControl::currentAccount();

        return $account instanceof Emp && strtoupper(trim((string) $account->dept)) === 'IT';
    }

    private function denied()
    {
        return response()->json(['status' => 403, 'message' => 'ย้ายจริง / ย้อนกลับ ได้เฉพาะ admin หรือพนักงานแผนก IT'], 403);
    }

    private function countBy(array $report, callable $filter, string $key)
    {
        return collect($report)->filter($filter)
            ->groupBy(fn ($i) => $i['company'] . ' · ' . $i[$key])
            ->map(fn ($l, $k) => ['name' => $k, 'count' => $l->count()])
            ->sortByDesc('count')->values();
    }
}
