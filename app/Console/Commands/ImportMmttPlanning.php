<?php

namespace App\Console\Commands;

use App\Services\MmttMigrationService;
use Illuminate\Console\Command;

/**
 * ย้ายงานค้างจาก mmtt (แผนผลิตเดิม) เข้า tb_planning — ตรรกะอยู่ที่ MmttMigrationService (ใช้ร่วมกับเมนู /system-migration)
 * ค่าเริ่มต้น = dry-run · --execute = เขียนจริง · CSV รายแถวที่ storage/app/mmtt-import/
 */
class ImportMmttPlanning extends Command
{
    protected $signature = 'planning:import-mmtt
        {--execute : เขียนข้อมูลจริง (ไม่ใส่ = dry-run)}
        {--groups=order,internal : กลุ่มที่จะย้าย คั่นด้วยคอมมา (order,internal,other)}
        {--prod-method-only : ย้ายเฉพาะวิธีล้าง (Remark3) ให้งานที่ย้ายจาก mmtt ไปแล้ว}
        {--rollback : ลบงานที่ย้ายจาก mmtt ทั้งชุด (ใช้คู่ --execute)}';

    protected $description = 'ย้ายงานค้างจาก mmtt (แผนผลิตเดิม) เข้า tb_planning — ค่าเริ่มต้นเป็น dry-run';

    public function handle(MmttMigrationService $svc): int
    {
        $execute = (bool) $this->option('execute');
        $groups = array_values(array_intersect(
            array_map('trim', explode(',', (string) $this->option('groups'))), array_keys(MmttMigrationService::GROUPS)
        ));
        $stats = $svc->stats();
        $this->info(($execute ? 'EXECUTE' : 'DRY-RUN') . ' · DB: ' . $stats['db']);

        if ($this->option('rollback')) {
            $r = $svc->rollback($execute);
            $this->table(['ตาราง', 'แถว'], array_map(fn ($n, $t) => [$t, $n], $r['counts'], array_keys($r['counts'])));
            $r['ok'] ? $this->info($r['message']) : $this->error($r['message']);
            return $r['ok'] ? self::SUCCESS : self::FAILURE;
        }

        if ($this->option('prod-method-only')) {
            $r = $svc->prodMethods($execute);
            $this->summary($r['report']);
            $this->line('รายละเอียดรายแถว: ' . MmttMigrationService::csvDir() . '/' . $svc->writeCsv($r['report'], 'prodmethod-' . ($execute ? 'execute' : 'dryrun')));
            $execute ? $this->info('เพิ่มวิธีล้างแล้ว ' . $r['added'] . ' งาน') : $this->warn('DRY-RUN: ยังไม่ได้เขียนข้อมูล');
            return self::SUCCESS;
        }

        $this->line('กลุ่ม: ' . implode(', ', $groups));
        try {
            $r = $execute ? $svc->migrate($groups) : $svc->analyze($groups);
        } catch (\Throwable $e) {
            $this->error('ย้ายไม่สำเร็จ (rollback ทั้งชุด): ' . $e->getMessage());
            return self::FAILURE;
        }
        $this->summary($r['report']);
        $this->line('รายละเอียดรายแถว: ' . MmttMigrationService::csvDir() . '/' . $svc->writeCsv($r['report'], $execute ? 'execute' : 'dryrun'));
        $execute
            ? $this->info('ย้ายแล้ว ' . $r['plannings'] . ' รายการ / ' . $r['headers'] . ' header')
            : $this->warn('DRY-RUN: ยังไม่ได้เขียนข้อมูล — ตรวจ CSV แล้วรันซ้ำพร้อม --execute');

        return self::SUCCESS;
    }

    private function summary(array $report): void
    {
        $rows = collect($report)->groupBy(fn ($i) => ($i['group'] ?? '-') . '|' . $i['action'])
            ->map(fn ($l, $k) => [...explode('|', $k), $l->count()])->values()->all();
        $this->table(['กลุ่ม', 'ผล', 'แถว'], $rows);
    }
}
