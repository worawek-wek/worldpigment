<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Department;
use App\Models\Machine;
use App\Models\Planning;
use App\Models\SemiPigment;

/**
 * รายงานการผลิต — เพิ่ม 2026-07-31
 *
 *  - machine()        : หน้ารายงานผลิตตามเครื่องจักร (ส่วนค้นหา + ผลลัพธ์)
 *  - machineOptions() : คืนเครื่องจักรตามแผนกที่เลือก (cascade dropdown)
 *  - employee()       : รายงานผลิตตามพนักงาน (placeholder)
 */
class ReportController extends Controller
{
    // รายชื่อแผนกที่เปิดใช้งาน (เติม dropdown แผนก) — value ใช้ "ชื่อแผนก" ให้ตรงกับ machine.dept
    private function activeDepartments()
    {
        return Department::where('is_active', 'Y')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);
    }

    public function machine()
    {
        return view('production-planning.report.machine', [
            'departments' => $this->activeDepartments(),
        ]);
    }

    // ตัวเลือกเครื่องจักรของแผนกที่เลือก (dept = ชื่อแผนกตรงกับ machine.dept)
    public function machineOptions(Request $request)
    {
        $dept = $request->get('dept');

        $machines = Machine::where('dept', $dept)
            ->orderBy('MBX', 'asc')
            ->get()
            ->map(fn (Machine $m) => [
                'id'    => $m->id,
                'code'  => $m->MBX,
                'label' => $m->displayLabel(),
            ])
            ->values();

        return response()->json([
            'status'   => 200,
            'machines' => $machines,
        ]);
    }

    // ตารางรายงานผลิตตามเครื่องจักร (ดึงจาก tb_planning เป็นหลัก) — จัดกลุ่มตามเครื่องจักร
    //  - แผนก       → tb_planning.company
    //  - เครื่องจักร  → tb_planning.machine_no (เก็บเป็น code เดียวกับ machine.MBX)
    //  - ช่วงวันที่   → tb_planning.inplan
    //
    // การจัดเรียง (ตามที่ผู้ใช้ต้องการ):
    //  - เรียงลำดับ "กลุ่มเครื่องจักร" ตาม inplan เก่าสุดในกลุ่ม (เก่าสุดขึ้นก่อน)
    //  - ภายในกลุ่ม เรียง inplan เก่าสุดขึ้นก่อน
    //  - แถว/กลุ่มที่ไม่มี inplan (NULL) จัดไว้ท้ายสุด
    public function machineTable(Request $request)
    {
        ['groups' => $groups, 'total' => $total] = $this->buildMachineReport($request);

        return view('production-planning.report.partials.machine-table', [
            'groups' => $groups,
            'total'  => $total,
        ]);
    }

    // บันทึกลำดับคิวใหม่ (drag & drop) ของ 1 บล็อก = เครื่องจักรเดียว + วันเดียว — 2026-08-08
    //  - รับ ids: array ของ tb_planning.id ที่เรียงตามลำดับใหม่แล้ว (จากบนลงล่าง)
    //  - เขียน queue_sort = 1..N ตามลำดับที่ส่งมา
    //  - การกันลากข้ามวัน/ข้ามเครื่องทำที่ฝั่ง UI (SortableJS) — ที่นี่เชื่อชุด id ที่ส่งมา
    public function machineQueueReorder(Request $request)
    {
        $ids = $request->input('ids', []);

        if (! is_array($ids) || empty($ids)) {
            return response()->json(['status' => 422, 'message' => 'ไม่มีรายการให้จัดคิว'], 422);
        }

        $ids = array_values(array_filter(array_map('intval', $ids)));

        foreach ($ids as $i => $id) {
            Planning::where('id', $id)->update(['queue_sort' => $i + 1]);
        }

        return response()->json(['status' => 200, 'message' => 'บันทึกลำดับคิวแล้ว']);
    }

    // สร้างข้อมูลรายงาน (query + จัดกลุ่มตามเครื่องจักร) ใช้ร่วมกันทั้งตารางบนจอ / Excel / PDF
    private function buildMachineReport(Request $request): array
    {
        $company    = $request->get('dept');        // ชื่อแผนก (ตรงกับ tb_planning.company)
        $machine_no = $request->get('machine_no');  // code เครื่องจักร
        $date_start = $request->get('date_start');
        $date_end   = $request->get('date_end');
        $search     = trim((string) $request->get('search')); // ค้นหาข้ามฟิลด์ (แบบหน้ารายการวางแผน)

        $rows = Planning::query()
            ->leftJoin('tb_planning_header', 'tb_planning_header.id', '=', 'tb_planning.planning_header_id')
            // ชื่อลูกค้า: customer.code = header.custno
            ->leftJoin('customer', 'customer.code', '=', \App\Support\LegacyCharset::col('tb_planning_header.custno')) // ข้าม charset ให้ใช้ index (10/12/2569)
            // ข้อมูลสินค้า (master): tb_products.product_code = tb_planning.itemno
            // → เติมคอลัมน์ Resin / CODE / Pack / สุ่มตัวอย่าง (2026-08-13)
            ->leftJoin('tb_products', 'tb_products.product_code', '=', 'tb_planning.itemno')
            // Temp (อ้างอิงตาม Product no): tb_products.temp_id → temp.id, แสดง temp.Temp1 (2026-08-20)
            ->leftJoin('temp', 'temp.id', '=', 'tb_products.temp_id')
            ->select([
                'tb_planning.id',
                'tb_planning.machine_no',
                'tb_planning.company', // แผนกของงาน — ใช้แบ่ง section ต่อแผนกใน PDF (2026-09-02)
                'tb_planning.inplan',
                'tb_planning.queue_sort', // ลำดับคิวที่จัดไว้ (ต่อเครื่อง+ต่อวัน) — NULL = ยังไม่จัดคิว
                'tb_planning.red_bill_code',
                'tb_planning.cycles', // รอบการผลิต → คอลัมน์ต่อจากเลขที่ใบเบิก ใน PDF/Excel (2026-09-08)
                'tb_planning.itemno',
                'tb_planning.lot',
                'tb_planning.senddate',       // กำหนดส่งทบทวน → แสดงในคอลัมน์ Revise (2026-08-20)
                'tb_planning.quantity',
                'tb_planning.weight', // น้ำหนัก TP (Weight)
                'tb_planning.planning_remark', // หมายเหตุวางแผน → คอลัมน์ Remark ใน PDF/Excel (เดิมใช้ tb_planning.remark)
                'customer.name as cust_name',
                // ข้อมูลสินค้าจาก tb_products (2026-08-13)
                'tb_products.resin as product_resin',
                'temp.Temp1 as product_temp',
                'tb_products.code as product_code_val',
                'tb_products.pack as product_pack',
                'tb_products.batch as product_batch',
                'tb_products.sampling as product_sampling',
                // Speed (RPM) ต่อเครื่องจักร: machine.speed_rpm (MBX = machine_no) — subquery กัน row ซ้ำ
                \Illuminate\Support\Facades\DB::raw('(SELECT m.speed_rpm FROM machine m WHERE m.MBX = tb_planning.machine_no LIMIT 1) AS speed_rpm'),
                // กลุ่มเครื่องจักร: machine.`group` (reserved word ต้อง backtick ใน raw SQL) — ใช้เรียงเครื่องใน PDF (2026-09-02)
                \Illuminate\Support\Facades\DB::raw('(SELECT m.`group` FROM machine m WHERE m.MBX = tb_planning.machine_no LIMIT 1) AS machine_group'),
                // ลำดับเครื่องจักร (machine.sort จากเมนูจัดการเครื่องจักร) — ใช้เรียงเครื่องต่อจากแผนก (14/12/2569)
                \Illuminate\Support\Facades\DB::raw('(SELECT m.sort FROM machine m WHERE m.MBX = tb_planning.machine_no LIMIT 1) AS machine_sort'),
            ])
            ->when(!empty($company), fn ($q) => $q->where('tb_planning.company', $company))
            ->when(!empty($machine_no), fn ($q) => $q->where('tb_planning.machine_no', $machine_no))
            ->when(!empty($date_start), fn ($q) => $q->whereDate('tb_planning.inplan', '>=', $date_start))
            ->when(!empty($date_end), fn ($q) => $q->whereDate('tb_planning.inplan', '<=', $date_end))
            // ค้นหาข้ามฟิลด์ในหน้านี้ + ชื่อลูกค้า (ยึดแนวเดียวกับ ProductionPlanController::dataQuery)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($w) use ($like) {
                    $w->where('tb_planning.machine_no', 'LIKE', $like)
                        ->orWhere('tb_planning.itemno', 'LIKE', $like)
                        ->orWhere('tb_planning.red_bill_code', 'LIKE', $like)
                        ->orWhere('tb_planning.lot', 'LIKE', $like)
                        ->orWhere('tb_planning_header.orderno', 'LIKE', $like)
                        ->orWhere('tb_planning_header.custno', 'LIKE', $like)
                        ->orWhere('customer.name', 'LIKE', $like);
                });
            })
            ->get();

        // ── สถานะวิธีการผลิต (tb_planning_prod_method): แนบขั้นตอนของแต่ละรายการผลิต ──
        // โหลดครั้งเดียวสำหรับทุก planning id แล้ว group ตาม planning_id
        $planningIds = $rows->pluck('id')->all();
        $stepsByPlanning = collect();
        if (!empty($planningIds)) {
            $stepsByPlanning = \Illuminate\Support\Facades\DB::table('tb_planning_prod_method as pm')
                ->leftJoin('tb_prod_method as m', 'm.id', '=', 'pm.prod_method_id')
                ->whereIn('pm.planning_id', $planningIds)
                ->orderBy('pm.work_date')
                ->orderBy('pm.start_time')
                ->orderBy('pm.sort')
                ->get([
                    'pm.planning_id',
                    'pm.work_date',
                    'pm.start_time',
                    'pm.end_time',
                    'pm.sort',
                    'm.name as method_name',
                ])
                ->groupBy('planning_id');
        }

        // ── Complaint & NCR (01/12/2569 ตามที่ผู้ใช้สั่ง): Item No ที่ตรงกับรหัสสินค้าในตาราง nc (ProdNo) ──
        //    ใช้แสดงข้อความ "อ่านข้อควรระวัง ในใบแดง" ใต้แถวงาน — ไม่กรองผล/ปีที่ร้องเรียน
        //    นับเฉพาะเรื่องที่ติ๊ก "แจ้งเตือนการผลิต" (nc.ProdAlert) ในฟอร์ม Complaint & NCR (10/12/2569 ตามที่ผู้ใช้สั่ง)
        //    โหลดครั้งเดียวสำหรับทุก itemno ในรายงาน → map itemno(ตัวพิมพ์ใหญ่) => จำนวนเรื่อง
        $itemnos = $rows->pluck('itemno')->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();
        $complaintCounts = [];
        if (!empty($itemnos)) {
            \Illuminate\Support\Facades\DB::table('nc')
                ->selectRaw('TRIM(ProdNo) AS prod, COUNT(*) AS cnt')
                ->where('ProdAlert', '<>', 0) // ไม่ติ๊ก (0) / NULL = ไม่นับ
                ->whereIn(\Illuminate\Support\Facades\DB::raw('TRIM(ProdNo)'), $itemnos)
                ->groupBy(\Illuminate\Support\Facades\DB::raw('TRIM(ProdNo)'))
                ->get()
                ->each(function ($r) use (&$complaintCounts) {
                    $key = mb_strtoupper($r->prod);
                    $complaintCounts[$key] = ($complaintCounts[$key] ?? 0) + (int) $r->cnt;
                });
        }

        // แนบ steps + คำนวณ job_key: "วัน" มาจาก inplan (tb_planning), "เวลา" มาจากขั้นตอนแรก
        // (tb_planning_prod_method.start_time) — ถ้าไม่มีขั้นตอน/ไม่มีเวลา ใช้ 00:00:00; ไม่มี inplan → null
        // (เดิมวันของ job_key อิง work_date ของขั้นตอน; เปลี่ยนมาใช้ inplan ให้ตรงกับ day_key — 15/08/2569)
        $rows->each(function ($it) use ($stepsByPlanning, $complaintCounts) {
            $steps = $stepsByPlanning->get($it->id, collect())->values();
            $it->steps = $steps;

            // จำนวนเรื่อง Complaint ของ Item No นี้ (0 = ไม่มี → ไม่แสดงข้อความเตือน)
            $it->complaint_count = $complaintCounts[mb_strtoupper(trim((string) $it->itemno))] ?? 0;

            $day = $it->inplan ? substr($it->inplan, 0, 10) : null; // วันของงาน = inplan
            if ($day) {
                // เวลาเริ่ม = start_time ของขั้นตอนแรก (query เรียง work_date,start_time มาแล้ว) ถ้ามี
                $first = $steps->first();
                $st = ($first && $first->start_time) ? substr($first->start_time, 0, 8) : '00:00:00';
                $it->job_key = $day.' '.$st;
            } else {
                $it->job_key = null;
            }

            // step_key = วันที่ + เวลา ของขั้นตอนแรก (work_date + start_time) — ใช้เรียงงานภายในเครื่อง
            // (16/12/2569 ตามที่ผู้ใช้สั่ง — เดิมใช้ job_key = วันที่ Inplan + เวลาของขั้นตอนแรก)
            // ขั้นตอนแรกไม่มี work_date → ใช้ job_key เดิมแทน · job_key ยังใช้หา "วันเก่าสุดของเครื่อง" ตามเดิม
            $first = $steps->first();
            if ($first && $first->work_date) {
                $st = $first->start_time ? substr($first->start_time, 0, 8) : '00:00:00';
                $it->step_key = substr($first->work_date, 0, 10).' '.$st;
            } else {
                $it->step_key = $it->job_key;
            }

            // วันของงาน (ใช้จัดกลุ่มคิวต่อวัน + กันลากข้ามวันฝั่ง UI) = inplan (= วันที่ของ job_key)
            $it->day_key    = $day;
            $it->queue_sort = $it->queue_sort === null ? null : (int) $it->queue_sort;
        });

        // เปรียบเทียบ key เวลา (รูปแบบ Y-m-d H:i:s เทียบ string ได้ตรงลำดับเวลา) — NULL/ว่าง ให้ไปท้ายสุด
        $compareInplan = function ($a, $b) {
            $a = $a ?: null;
            $b = $b ?: null;
            if ($a === $b) {
                return 0;
            }
            if ($a === null) {
                return 1;   // ไม่มีวันที่ → ท้ายสุด
            }
            if ($b === null) {
                return -1;
            }
            return strcmp($a, $b); // เก่าสุดขึ้นก่อน
        };

        // จัดกลุ่มตามเครื่องจักร (ค่าว่าง = "ไม่ระบุเครื่องจักร")
        $groups = $rows
            ->groupBy(fn ($r) => ($r->machine_no === null || $r->machine_no === '') ? '' : $r->machine_no)
            ->map(function ($items, $machine) use ($compareInplan) {
                // เรียงภายในกลุ่มเครื่อง:
                //   1) วันเก่าก่อน (day_key; ไม่มีวัน → ท้ายสุด)
                //   2) ภายในวันเดียวกัน: ลำดับคิวที่จัดไว้ (queue_sort) มาก่อน — ยังไม่จัดคิว (NULL) ไปท้ายวัน
                //   3) fallback: วันที่ + เวลาเริ่มของขั้นตอนแรก (step_key — 16/12/2569) แล้วตามด้วย id
                $sorted = $items->sort(function ($x, $y) use ($compareInplan) {
                    $c = $compareInplan($x->day_key, $y->day_key);
                    if ($c !== 0) {
                        return $c;
                    }

                    $qx = $x->queue_sort;
                    $qy = $y->queue_sort;
                    if ($qx !== null || $qy !== null) {
                        if ($qx === null) {
                            return 1;   // ยังไม่จัดคิว → ท้ายวัน
                        }
                        if ($qy === null) {
                            return -1;
                        }
                        if ($qx !== $qy) {
                            return $qx <=> $qy;
                        }
                    }

                    // วันที่ + เวลาของขั้นตอนแรก (step_key) — 16/12/2569
                    $c = $compareInplan($x->step_key, $y->step_key);
                    return $c !== 0 ? $c : ($x->id <=> $y->id);
                })->values();

                // job_key เก่าสุดของกลุ่ม (ข้ามค่า NULL/ว่าง)
                $minKey = $sorted->pluck('job_key')->filter()->sort()->first();

                return [
                    'machine'   => $machine,
                    'company'   => (string) ($sorted->first()->company ?? ''),
                    // ลำดับเครื่องจักร (machine.sort) — ไม่มีในตาราง machine = null (ไปท้ายแผนก)
                    'sort'      => $sorted->first()->machine_sort === null ? null : (int) $sorted->first()->machine_sort,
                    'min'       => $minKey ?: null,
                    // Speed (RPM) ต่อเครื่องจักร — ทุก item ในกลุ่มเดียวกันมีค่าเท่ากัน จึงหยิบจากตัวแรก
                    'speed_rpm' => $sorted->first()->speed_rpm ?? null,
                    'items'     => $sorted,
                ];
            })
            // เรียงลำดับกลุ่มเครื่อง (14/12/2569 ตามที่ผู้ใช้สั่ง):
            //   แผนก → machine.sort → inplan เก่าสุดในกลุ่ม → ชื่อเครื่อง
            ->sort([self::class, 'compareMachineBlocks'])
            ->values();

        return [
            'groups'  => $groups,
            'total'   => $rows->count(),
            'filters' => [
                'dept'       => $company,
                'machine_no' => $machine_no,
                'date_start' => $date_start,
                'date_end'   => $date_end,
                'search'     => $search,
            ],
        ];
    }

    // เปรียบเทียบบล็อกเครื่องจักร 2 บล็อก (14/12/2569 ตามที่ผู้ใช้สั่ง):
    //   1) แผนก (company) ตามตัวอักษร — ว่างท้ายสุด
    //   2) ลำดับเครื่องจักร machine.sort น้อยก่อน — เครื่องที่ไม่มีในตาราง machine ท้ายสุด
    //   3) inplan เก่าสุดของบล็อก (min) — ไม่มีวันที่ท้ายสุด
    //   4) ชื่อเครื่อง (machine_no)
    public static function compareMachineBlocks(array $a, array $b): int
    {
        $da = (string) ($a['company'] ?? '');
        $db = (string) ($b['company'] ?? '');
        if ($da !== $db) {
            if ($da === '') {
                return 1;
            }
            if ($db === '') {
                return -1;
            }
            return strcmp($da, $db);
        }

        $sa = $a['sort'] ?? null;
        $sb = $b['sort'] ?? null;
        if ($sa !== $sb) {
            if ($sa === null) {
                return 1;
            }
            if ($sb === null) {
                return -1;
            }
            return $sa <=> $sb;
        }

        $ma = $a['min'] ?: null;
        $mb = $b['min'] ?: null;
        if ($ma !== $mb) {
            if ($ma === null) {
                return 1;
            }
            if ($mb === null) {
                return -1;
            }
            return strcmp($ma, $mb);
        }

        return strcmp((string) $a['machine'], (string) $b['machine']);
    }

    // จัดบล็อกเครื่องจักร (จาก buildMachineReport) เป็น section ต่อคู่ "แผนก (company) + หน่วยย่อย (group)"
    // ใช้ร่วมกันทั้ง PDF และ Excel (2026-09-02) — group ต่างกัน = คนละ section
    //  - ภายใน section เรียงบล็อกตามลำดับเดิม (inplan เก่าสุดของบล็อก = min)
    //  - เรียง section: แผนกตามตัวอักษร (ว่างท้ายสุด) → group แบบ natural (ว่าง/NULL = "ไม่ระบุ" ท้ายสุด)
    //  - คืน collection ของ ['dept','group','count','blocks'] (ยังไม่มี summary — ให้ผู้เรียกประกอบเอง)
    private function machineSections(\Illuminate\Support\Collection $groups): \Illuminate\Support\Collection
    {
        return collect($groups)
            // แนบ dept + group ของบล็อก (ทุก item ในบล็อกคือเครื่องเดียว → dept/group เท่ากัน)
            ->map(function ($blk) {
                $blk['company']       = (string) ($blk['items']->first()->company ?? '');
                $blk['machine_group'] = trim((string) ($blk['items']->first()->machine_group ?? ''));
                return $blk;
            })
            ->groupBy(fn ($blk) => $blk['company'].'||'.$blk['machine_group'])
            ->map(function ($blocks) {
                // ภายใน section: machine.sort → inplan เก่าสุด → ชื่อเครื่อง (14/12/2569)
                $blocks = $blocks->sort([self::class, 'compareMachineBlocks'])->values();

                $first = $blocks->first();

                return [
                    'dept'   => $first['company'],
                    'group'  => $first['machine_group'],
                    'count'  => $blocks->sum(fn ($blk) => $blk['items']->count()),
                    'blocks' => $blocks,
                ];
            })
            ->sort(function ($a, $b) {
                if ($a['dept'] !== $b['dept']) {
                    if ($a['dept'] === '') {
                        return 1;
                    }
                    if ($b['dept'] === '') {
                        return -1;
                    }
                    return strcmp($a['dept'], $b['dept']);
                }
                if ($a['group'] === $b['group']) {
                    return 0;
                }
                if ($a['group'] === '') {
                    return 1;
                }
                if ($b['group'] === '') {
                    return -1;
                }
                return strnatcasecmp($a['group'], $b['group']);
            })
            ->values();
    }

    // Export Excel (.xls) — แบ่ง section ต่อ (แผนก + หน่วยย่อย/group) แต่ละ section ขึ้นหน้าใหม่ (print) เหมือน PDF
    public function machineExcel(Request $request)
    {
        ['groups' => $groups, 'total' => $total, 'filters' => $filters] = $this->buildMachineReport($request);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('รายงานผลิตตามเครื่องจักร');

        // คอลัมน์ตามฟอร์ม — คอลัมน์ที่ยังไม่มีข้อมูลใน tb_planning เว้นค่าว่างไว้ก่อน
        // (Revise, TP, Resin, CODE, Packaging, Batch, สุ่มตัวอย่าง)
        // Speed (RPM) ย้ายไปแสดงต่อท้ายหัวกลุ่มเครื่องจักรแทน (2026-08-13)
        // รอบการผลิต ย้ายมาไว้ก่อน Remark (2026-09-14) → คอลัมน์ P (เดิม F); PRODUCT NO..สุ่มตัวอย่าง เลื่อนซ้าย 1 ช่อง
        $headers = [
            '#', 'วันที่ลงแผน', 'Revise', 'Cust Name', 'เลขที่ใบเบิก', 'PRODUCT NO', 'LOT',
            'น้ำหนักออเดอร์', 'TP', 'Resin', 'Temp', 'CODE', 'Packaging', 'Batch',
            'สุ่มตัวอย่าง', 'รอบการผลิต', 'Remark',
        ];
        $cols    = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q'];
        $lastCol = 'Q';
        $weightCol = 'H'; // คอลัมน์น้ำหนักออเดอร์ (ใช้ทำผลรวมต่อเครื่อง) — เลื่อนจาก I เพราะย้ายรอบการผลิตไปก่อน Remark

        // แบ่งเป็น section ต่อ (แผนก + หน่วยย่อย/group) เหมือน PDF — group ต่างกัน = คนละ section
        $sections = $this->machineSections($groups);

        $r = 1;

        if ($total === 0) {
            // ไม่มีข้อมูล → หัวรายงาน + หัวสรุป (ทุกแผนก, 0) + ข้อความ
            $sheet->setCellValue("A{$r}", 'รายงานผลิตตามเครื่องจักร');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $r++;

            $sheet->setCellValue("A{$r}", $this->machineSectionSummary($filters, $filters['dept'] ?: 'ทุกแผนก', '-', 0));
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $r += 2;

            $sheet->setCellValue("A{$r}", 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        } else {
            $sectionIndex = 0;
            foreach ($sections as $sec) {
                // แต่ละ section (แผนก+group) ขึ้นหน้าใหม่ตอนพิมพ์ (ยกเว้น section แรก)
                // setBreak วางที่แถวสุดท้ายของ section ก่อนหน้า → row ถัดไป (หัว section นี้) เริ่มหน้าใหม่
                if ($sectionIndex > 0) {
                    $sheet->setBreak('A'.($r - 1), \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet::BREAK_ROW);
                }
                $sectionIndex++;

                $deptLabel  = $sec['dept'] !== '' ? $sec['dept'] : 'ไม่ระบุแผนก';
                $groupLabel = $sec['group'] !== '' ? $sec['group'] : 'ไม่ระบุ';

                // หัวรายงาน (พิมพ์ซ้ำต่อ section)
                $sheet->setCellValue("A{$r}", 'รายงานผลิตตามเครื่องจักร');
                $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
                $sheet->getStyle("A{$r}")->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $r++;

                // หัวสรุปต่อ section: แผนก + หน่วยย่อย (group เดียว) + พบ N รายการ
                $sheet->setCellValue("A{$r}", $this->machineSectionSummary($filters, $deptLabel, $groupLabel, $sec['count']));
                $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
                $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $r += 2;

                // แถวหัวตาราง
                foreach ($headers as $i => $h) {
                    $sheet->setCellValue($cols[$i].$r, $h);
                }
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('E9ECEF');
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getAlignment()->setWrapText(true);
                // คอลัมน์ วันที่ลงแผน (B) พื้นน้ำเงิน — ให้เหมือนฝั่งเว็บ/PDF
                $sheet->getStyle("B{$r}")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('CFE2FF');
                $sheet->getStyle("B{$r}")->getFont()->getColor()->setRGB('084298');
                $r++;

                $rownum = 0;
                foreach ($sec['blocks'] as $group) {
                    $machineLabel = $group['machine'] !== '' ? $group['machine'] : 'ไม่ระบุเครื่องจักร';

                    // หัวกลุ่มเครื่องจักร — ต่อท้ายด้วย Speed (RPM) ในวงเล็บ (ถ้ามีค่า)
                    $machineHeader = 'เครื่องจักร: '.$machineLabel;
                    if (!empty($group['speed_rpm'])) {
                        $machineHeader .= ' (Speed RPM: '.$group['speed_rpm'].')';
                    }
                    $sheet->setCellValue("A{$r}", $machineHeader);
                    $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
                    $sheet->getStyle("A{$r}")->getFont()->setBold(true);
                    $sheet->getStyle("A{$r}")->getFill()
                        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('F1F3F5');
                    $r++;

                    $groupSum = 0;
                    foreach ($group['items'] as $it) {
                        // แถวขั้นตอน "สถานะวิธีการผลิต / การล้าง" (แสดงก่อนแถวผลิต)
                        foreach ($it->steps as $s) {
                            $sheet->setCellValue("A{$r}", '↳');
                            $sheet->setCellValue("B{$r}", $s->work_date ? \Carbon\Carbon::parse($s->work_date)->format('d/m/Y') : '');
                            $desc = 'ขั้นตอน: '.($s->method_name ?: '-')
                                .' ('.($s->start_time ? substr($s->start_time, 0, 5) : '--').'–'.($s->end_time ? substr($s->end_time, 0, 5) : '--').')';
                            $sheet->setCellValue("C{$r}", $desc);
                            $sheet->mergeCells("C{$r}:{$lastCol}{$r}");
                            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
                                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                                ->getStartColor()->setRGB('F8F9FA');
                            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setItalic(true);
                            $r++;
                        }

                        // แถวผลิตสินค้า
                        $sheet->setCellValue("A{$r}", ++$rownum);
                        $sheet->setCellValue("B{$r}", $it->inplan ? \Carbon\Carbon::parse($it->inplan)->format('d/m/Y') : '-');
                        // คอลัมน์ วันที่ลงแผน (B) พื้นน้ำเงิน — ให้เหมือนฝั่งเว็บ/PDF
                        $sheet->getStyle("B{$r}")->getFill()
                            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                            ->getStartColor()->setRGB('CFE2FF');
                        $sheet->getStyle("B{$r}")->getFont()->getColor()->setRGB('084298');
                        $sheet->setCellValue("C{$r}", $it->senddate ? \Carbon\Carbon::parse($it->senddate)->format('d/m/Y') : '');  // Revise = senddate (กำหนดส่งทบทวน)
                        $sheet->setCellValue("D{$r}", $it->cust_name ?: '-');
                        $sheet->setCellValue("E{$r}", $it->red_bill_code ?: '-');
                        $sheet->setCellValueExplicit("F{$r}", $it->itemno ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        $sheet->setCellValue("G{$r}", $it->lot ?: '-');
                        $sheet->setCellValue("H{$r}", $it->quantity !== null ? number_format($it->quantity, 2) : '-');
                        $sheet->setCellValue("I{$r}", $it->weight !== null ? number_format($it->weight, 2) : '');  // TP = น้ำหนัก TP (Weight)
                        $sheet->setCellValueExplicit("J{$r}", $it->product_resin ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);   // Resin (tb_products.resin)
                        $sheet->setCellValueExplicit("K{$r}", $it->product_temp ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);   // Temp (temp.Temp1 via tb_products.temp_id)
                        $sheet->setCellValueExplicit("L{$r}", $it->product_code_val ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); // CODE (tb_products.code)
                        $sheet->setCellValueExplicit("M{$r}", $it->product_pack ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);   // Packaging (tb_products.pack)
                        $sheet->setCellValueExplicit("N{$r}", $it->product_batch ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);  // Batch (tb_products.batch)
                        $sheet->setCellValueExplicit("O{$r}", $it->product_sampling ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); // สุ่มตัวอย่าง (tb_products.sampling)
                        $sheet->setCellValueExplicit("P{$r}", $it->cycles ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); // รอบการผลิต (tb_planning.cycles) — ย้ายมาก่อน Remark (2026-09-14)
                        $sheet->setCellValue("Q{$r}", $it->planning_remark ?: '');  // Remark = หมายเหตุวางแผน (tb_planning.planning_remark)
                        $groupSum += (float) ($it->quantity ?? 0);
                        $r++;

                        // Item No ตรงกับรหัสสินค้าในระบบ Complaint & NCR (nc.ProdNo) → แถวเตือนใต้แถวงาน (01/12/2569 ตามที่ผู้ใช้สั่ง)
                        if (!empty($it->complaint_count)) {
                            $sheet->setCellValue("B{$r}", 'อ่านข้อควรระวัง ในใบแดง (Item No นี้มีประวัติ Complaint '.number_format($it->complaint_count).' เรื่อง)');
                            $sheet->mergeCells("B{$r}:{$lastCol}{$r}");
                            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
                                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                                ->getStartColor()->setRGB('FFF1F2');
                            $sheet->getStyle("B{$r}")->getFont()->setBold(true)->getColor()->setRGB('DC2626');
                            $r++;
                        }
                    }

                    // แถวรวมต่อเครื่องจักร — คอลัมน์เลื่อนเพราะย้ายรอบการผลิตไปก่อน Remark (2026-09-14):
                    // "N รายการ" ใต้ PRODUCT NO (F) · ผลรวมน้ำหนักใต้ น้ำหนักออเดอร์ (H)
                    $sheet->setCellValue("A{$r}", 'รวม '.$machineLabel);
                    $sheet->mergeCells("A{$r}:E{$r}"); // ครอบ # ถึง เลขที่ใบเบิก
                    $sheet->setCellValue("F{$r}", $group['items']->count().' รายการ');
                    $sheet->setCellValue("{$weightCol}{$r}", number_format($groupSum, 2));
                    $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
                    $r++;
                }
            }
        }

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = 'report-machine-'.now()->format('Ymd-His').'.xls';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.ms-excel',
        ]);
    }

    // Export PDF — คงรูปแบบจัดกลุ่มตามเครื่องจักรเหมือนบนหน้าจอ
    public function machinePdf(Request $request)
    {
        ['groups' => $groups, 'filters' => $filters] = $this->buildMachineReport($request);

        // แบ่ง PDF เป็น section ต่อ "แผนก (company) + หน่วยย่อย (group)" — แต่ละคู่ขึ้นหน้าใหม่ + พิมพ์หัวสรุปซ้ำ (2026-09-02)
        //  - group ต่างกัน = คนละ section = ขึ้นหน้าใหม่ (แม้อยู่แผนกเดียวกัน)
        //  - "พบ N รายการ" = จำนวนเฉพาะ section (แผนก+group) นั้น
        $sections = $this->machineSections($groups)
            ->map(function ($sec) use ($filters) {
                $deptLabel  = $sec['dept'] !== '' ? $sec['dept'] : 'ไม่ระบุแผนก';
                $groupLabel = $sec['group'] !== '' ? $sec['group'] : 'ไม่ระบุ';

                $sec['summary'] = $this->machineSectionSummary($filters, $deptLabel, $groupLabel, $sec['count']);
                return $sec;
            });

        // ไม่มีข้อมูลเลย → คง 1 section ว่างไว้เพื่อให้ PDF ยังพิมพ์หัว + ข้อความ "ไม่พบข้อมูล"
        if ($sections->isEmpty()) {
            $sections = collect([[
                'dept'    => $filters['dept'] ?: '',
                'count'   => 0,
                'blocks'  => collect(),
                'summary' => $this->machineSectionSummary($filters, $filters['dept'] ?: 'ทุกแผนก', '-', 0),
            ]]);
        }

        $html = view('production-planning.report.partials.machine-pdf', [
            'sections' => $sections,
        ])->render();

        // แนวหน้าแรก = ตาม section แรก (หน้าแรกไม่มี <pagebreak> นำหน้า จึงต้องตั้งที่ constructor)
        //   CP = แนวนอน (A4-L, 17 คอลัมน์) · แผนกอื่น = แนวตั้ง (A4, 11 คอลัมน์) (2026-09-12)
        $first     = $sections->first();
        $firstIsCp = is_array($first) && (($first['dept'] ?? '') === 'CP');
        $format    = $firstIsCp ? 'A4-L' : 'A4';

        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => $format, // แนวหน้าแรกตาม section แรก (สลับแนวต่อ section ด้วย <pagebreak> ใน blade)
            'margin_left'   => 6,
            'margin_right'  => 6,
            'margin_top'    => 8,
            'margin_bottom' => 8,
            // บล็อกเครื่องจักร (table.block page-break-inside:avoid) ไม่พอหน้า → ขึ้นหน้าใหม่ทั้งบล็อก (14/12/2569)
            //   shrink_tables_to_fit = 1 → ห้ามย่อตารางให้ยัดลงหน้า (ค่าเริ่มต้น 1.4 จะย่อตัวอักษรแทนการย้ายหน้า)
            //   tableMinSizePriority  → บล็อกที่ยาวเกิน 1 หน้าเต็ม ตัดข้ามหน้าตามปกติ (ไม่ย่อ)
            'shrink_tables_to_fit' => 1,
            'tableMinSizePriority' => true,
        ]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont   = true;
        $mpdf->SetFont('sarabun');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="report-machine.pdf"',
        ]);
    }

    // ข้อความสรุปเงื่อนไขค้นหาแบบเดิม (ป้าย "เครื่องจักร: …", ยอดรวมทั้งหมด)
    // ⚠ ปัจจุบัน "ไม่มีผู้เรียกแล้ว" — ตั้งแต่ 02/09/2569 ทั้ง PDF และ Excel เปลี่ยนไปใช้
    //   machineSectionSummary() (แบ่งต่อ section แผนก+group, ป้าย "หน่วยย่อย"). เก็บไว้เผื่อ
    //   ต้องการหัวสรุปรวมทั้งรายงานแบบเดิมอีกครั้ง
    private function filterSummary(array $filters, int $total): string
    {
        $parts = [];
        $parts[] = 'แผนก: '.($filters['dept'] ?: 'ทุกแผนก');
        $parts[] = 'เครื่องจักร: '.($filters['machine_no'] ?: 'ทุกเครื่องจักร');

        $ds = $filters['date_start'] ? \Carbon\Carbon::parse($filters['date_start'])->format('d/m/Y') : '-';
        $de = $filters['date_end'] ? \Carbon\Carbon::parse($filters['date_end'])->format('d/m/Y') : '-';
        $parts[] = 'ช่วงวันที่ Inplan: '.$ds.' - '.$de;
        if (!empty($filters['search'])) {
            $parts[] = 'คำค้น: '.$filters['search'];
        }
        $parts[] = 'พบ '.number_format($total).' รายการ';

        return implode('   |   ', $parts);
    }

    // หัวสรุปต่อ section (แผนก + หน่วยย่อย/group) ในรายงานเครื่องจักร — ใช้ทั้ง PDF และ Excel (2026-09-02)
    //  - ต่างจาก filterSummary(): แสดง "หน่วยย่อย" (= group ของเครื่อง) แทน "เครื่องจักร",
    //    และ "พบ N รายการ" = จำนวนเฉพาะ section (ไม่ใช่ยอดรวม)
    private function machineSectionSummary(array $filters, string $deptLabel, string $groupText, int $count): string
    {
        $parts = [];
        $parts[] = 'แผนก: '.$deptLabel;
        $parts[] = 'หน่วยย่อย: '.($groupText !== '' ? $groupText : '-');

        $ds = $filters['date_start'] ? \Carbon\Carbon::parse($filters['date_start'])->format('d/m/Y') : '-';
        $de = $filters['date_end'] ? \Carbon\Carbon::parse($filters['date_end'])->format('d/m/Y') : '-';
        $parts[] = 'ช่วงวันที่ Inplan: '.$ds.' - '.$de;
        if (!empty($filters['search'])) {
            $parts[] = 'คำค้น: '.$filters['search'];
        }
        $parts[] = 'พบ '.number_format($count).' รายการ';

        return implode('   |   ', $parts);
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  รายงานการขาดวัตถุดิบ — 2026-08-13
    //
    //  รายการงานผลิต (tb_planning) ที่ "ยังไม่ปิดงาน" (end_job != 'Y' รวม NULL)
    //  กรองด้วยแผนก (company) — ตารางแบนราบ ไม่จัดกลุ่ม + export Excel/PDF
    //
    //  หมายเหตุ: ตอนนี้ยังไม่มีตารางสต๊อกวัตถุดิบผูกกับ planning ใน DB จึงยังไม่เช็ค
    //  ปริมาณวัตถุดิบจริง — รายงานนี้คือ "งานที่ยังค้าง (ยังไม่ปิดงาน)" ตามที่ผู้ใช้ระบุ
    //  หากต้องเสริมเงื่อนไข "ขาดวัตถุดิบ" จริงในภายหลัง ให้เพิ่มใน buildMaterialShortageReport()
    // ─────────────────────────────────────────────────────────────────────────
    public function materialShortage()
    {
        return view('production-planning.report.material-shortage', [
            'departments' => $this->activeDepartments(),
        ]);
    }

    // ตารางรายงาน (AJAX)
    public function materialShortageTable(Request $request)
    {
        ['rows' => $rows, 'total' => $total] = $this->buildMaterialShortageReport($request);

        return view('production-planning.report.partials.material-shortage-table', [
            'rows'  => $rows,
            'total' => $total,
        ]);
    }

    // สร้างข้อมูลรายงาน (query กลาง) ใช้ร่วมทั้งจอ/Excel/PDF
    //  - แผนก → COALESCE(tb_planning.company, tb_planning_header.company) ให้ตรงกับที่หน้าอื่นใช้
    //  - เงื่อนไขแกน: end_job != 'Y' (นับ NULL เป็น "ยังไม่ปิดงาน" ด้วย)
    //  - เรียงตาม inplan เก่า→ใหม่ (ไม่มีวันที่ → ท้ายสุด)
    private function buildMaterialShortageReport(Request $request): array
    {
        $dept = $request->get('dept'); // ชื่อแผนก (ตรงกับ company)

        $rows = Planning::query()
            ->leftJoin('tb_planning_header', 'tb_planning_header.id', '=', 'tb_planning.planning_header_id')
            // ชื่อลูกค้า: customer.code = header.custno
            ->leftJoin('customer', 'customer.code', '=', \App\Support\LegacyCharset::col('tb_planning_header.custno')) // ข้าม charset ให้ใช้ index (10/12/2569)
            // สถานะ QC: tb_planning.qc_status เก็บเป็น id → join หา name จาก master (09/09/2569)
            ->leftJoin('tb_qc_status', 'tb_qc_status.id', '=', 'tb_planning.qc_status')
            ->select([
                'tb_planning.id',
                'tb_planning.machine_no',
                'tb_planning.inplan',
                'tb_planning.itemno',
                'tb_planning.lot',
                'tb_planning.quantity',   // หนัก (น้ำหนักออเดอร์)
                'tb_planning.weight',     // น้ำหนัก TP
                'tb_planning.planning_status',
                'tb_planning.company as item_company',
                'tb_planning_header.company as header_company',
                'tb_planning_header.orderno',
                'tb_planning_header.custno',
                'tb_planning_header.saleno',              // SaleNo
                'tb_planning_header.mdate as order_date', // Order Date
                'customer.name as cust_name',
                // Cust Due: กำหนดที่ลูกค้าต้องการ — ใช้ของ item ก่อน ถ้าว่าง fallback header
                'tb_planning.custwant as item_custwant',
                'tb_planning_header.custwant as header_custwant',
                'tb_planning.start_date', // เริ่มผลิต
                'tb_planning.qc_date',    // วันที่ส่ง QC
                'tb_planning.qc_time',    // เวลาที่ส่ง QC
                'tb_qc_status.name as qc_status',  // สถานะ QC (แปลง id → ชื่อจาก master)
                'tb_planning.red_bill_code', // เลขที่ใบแดง
                'tb_planning.senddate',      // กำหนดส่งทบทวน → แสดงในคอลัมน์ Revise (PDF)
                'tb_planning.shortage_remark', // ขาดวัตถุดิบ (พิมพ์เองในฟอร์ม planning item) → คอลัมน์ "ขาดวัตถุดิบ"
            ])
            // แกนของรายงาน: เฉพาะงานที่ยังไม่ปิดงาน (นับ NULL ด้วย)
            ->where(function ($q) {
                $q->where('tb_planning.end_job', '!=', 'Y')
                    ->orWhereNull('tb_planning.end_job');
            })
            // กรองแผนก: ใช้แผนกจริงของ item ก่อน ถ้าว่าง fallback ไป header
            ->when(!empty($dept), function ($q) use ($dept) {
                $q->whereRaw('COALESCE(tb_planning.company, tb_planning_header.company) = ?', [$dept]);
            })
            // เรียงลำดับ:
            //  1) สถานะปัจจุบัน (planning_status) ตามชื่อ — ค่าว่าง/NULL อยู่หน้าสุด
            //  2) เครื่องจักร (machine_no) ตามชื่อ — ค่าว่าง/NULL อยู่หน้าสุด
            //  3) inplan เก่า→ใหม่ (ไม่มีวันที่ท้ายสุด) แล้ว id
            ->orderByRaw("CASE WHEN tb_planning.planning_status IS NULL OR tb_planning.planning_status = '' THEN 0 ELSE 1 END ASC")
            ->orderBy('tb_planning.planning_status', 'asc')
            ->orderByRaw("CASE WHEN tb_planning.machine_no IS NULL OR tb_planning.machine_no = '' THEN 0 ELSE 1 END ASC")
            ->orderBy('tb_planning.machine_no', 'asc')
            ->orderByRaw('tb_planning.inplan IS NULL, tb_planning.inplan ASC')
            ->orderBy('tb_planning.id', 'asc')
            ->get();

        // ── ขาด Semi: ดึงคำร้องขอ semi ที่ทำไว้กับ "แผนการผลิตนี้" (tb_semi_pigment, type=semi)
        //    เฉพาะสถานะ request/approved จับคู่ด้วย planning_id = tb_planning.id
        //    (หมายเหตุ: tb_semi_pigment.itemno = รหัสของตัว semi ที่ขาด ไม่ใช่ itemno ของงาน
        //     จึงต้องจับคู่ด้วย planning_id ไม่ใช่ itemno)
        //    รวม 3 ฟิลด์จาก modal แก้ไข Semi (itemno ของ semi + semi_code + primary_color)
        //    มาไว้ใน "คอลัมน์เดียว" (lack_semi) คั่นด้วย ", " — ตัดค่าว่าง/ซ้ำ
        $planningIds = $rows->pluck('id')->filter()->unique()->values();

        $semiByPlanning = collect();
        if ($planningIds->isNotEmpty()) {
            $semiByPlanning = SemiPigment::query()
                // header ของ semi — ใช้เช็คว่าปิดออเดอร์หรือยัง
                ->leftJoin('tb_planning_header as ph', 'ph.id', '=', 'tb_semi_pigment.planning_header_id')
                ->where('tb_semi_pigment.type', 'semi')
                ->whereIn('tb_semi_pigment.status', [SemiPigment::STATUS_REQUEST, SemiPigment::STATUS_APPROVED])
                ->whereIn('tb_semi_pigment.planning_id', $planningIds)
                // ดึงเฉพาะ semi ที่ยังไม่ปิดออเดอร์: tb_planning_header.end_order != 'Y' (รวม NULL)
                ->where(function ($q) {
                    $q->where('ph.end_order', '!=', 'Y')->orWhereNull('ph.end_order');
                })
                ->get([
                    'tb_semi_pigment.planning_id',
                    'tb_semi_pigment.itemno',
                    'tb_semi_pigment.semi_code',
                    'tb_semi_pigment.primary_color',
                ])
                ->groupBy('planning_id');
        }

        // ดึงค่าไม่ซ้ำ/ไม่ว่างของฟิลด์หนึ่งจากกลุ่ม record → array
        $distinctValues = function ($group, string $field): array {
            return $group
                ->pluck($field)
                ->map(fn ($v) => trim((string) $v))
                ->filter()
                ->unique()
                ->values()
                ->all();
        };

        // ── ขาดวัตถุดิบ: ใช้ข้อความอิสระจาก tb_planning.shortage_remark ของงานแถวนั้นตรง ๆ — 25/08/2569
        //    (เดิมประกอบจาก itemno ของคำขอ pigment ในตาราง tb_pigment — เปลี่ยนมาใช้ค่าที่ผู้ใช้
        //     พิมพ์เองในช่อง "ขาดวัตถุดิบ (Shortage Remark)" ของฟอร์มแก้ไข planning item แทน)

        foreach ($rows as $row) {
            $group = $semiByPlanning->get($row->id) ?? collect();

            if ($group->isEmpty()) {
                $row->lack_semi = ''; // งานนี้ไม่มีคำร้องขอ semi → เว้นว่าง
            } else {
                // รหัสสินค้า (itemno ของ semi) ก่อน แล้วตามด้วย semi_code / primary_color (คั่นด้วย ", ")
                $parts = array_merge(
                    $distinctValues($group, 'itemno'),
                    $distinctValues($group, 'semi_code'),
                    $distinctValues($group, 'primary_color'),
                );
                $row->lack_semi = implode(', ', $parts);
            }

            // ขาดวัตถุดิบ: ข้อความจาก tb_planning.shortage_remark (พิมพ์เอง) ของงานแถวนี้
            $row->lack_pigment = trim((string) $row->shortage_remark);
        }

        // ── กรองให้เหลือเฉพาะงานที่ "ขาดจริง" (03/09/2569) ──────────────────────
        //    แกนยังเป็นงานที่ยังไม่ปิดงานเหมือนเดิม แต่ตัดแถวที่ไม่ได้ขาดอะไรออก
        //    เงื่อนไข OR: มีขาด semi (lack_semi) หรือ ขาดวัตถุดิบ (lack_pigment = shortage_remark)
        //    อย่างใดอย่างหนึ่งก็แสดง — งานที่ไม่ขาดทั้งสองอย่างจะไม่ขึ้น
        $rows = $rows
            ->filter(fn ($row) => $row->lack_semi !== '' || $row->lack_pigment !== '')
            ->values();

        // ── เรียงให้ตรงกับตารางฝั่งเว็บ (DataTables) — 14/09/2569 ─────────────────
        //    ขาดวัตถุดิบ → ขาด semi → Cust Due (ascending ตามตัวอักษร/วันที่)
        //    ค่าว่าง/NULL ตกไปท้ายสุดในทุกระดับ
        //    PHP 8 sort เสถียร ⇒ ลำดับ SQL เดิม (สถานะ→เครื่อง→inplan) เป็น tiebreaker เมื่อ 3 คีย์เท่ากัน
        $emptyLast = function (string $a, string $b): int {
            $ae = $a === '';
            $be = $b === '';
            if ($ae !== $be) {
                return $ae ? 1 : -1; // ค่าว่างไปท้ายสุด
            }
            return strcmp($a, $b);
        };
        $custDueKey = function ($row): string {
            $due = $row->item_custwant ?: $row->header_custwant;
            return $due ? \Carbon\Carbon::parse($due)->format('Y-m-d') : '';
        };
        $rows = $rows->sort(function ($a, $b) use ($emptyLast, $custDueKey) {
            return $emptyLast((string) $a->lack_pigment, (string) $b->lack_pigment)
                ?: $emptyLast((string) $a->lack_semi, (string) $b->lack_semi)
                ?: $emptyLast($custDueKey($a), $custDueKey($b));
        })->values();

        return [
            'rows'    => $rows,
            'total'   => $rows->count(),
            'filters' => [
                'dept' => $dept,
            ],
        ];
    }

    // ข้อความสรุปเงื่อนไข (หัว Excel/PDF) ของรายงานการขาดวัตถุดิบ
    private function materialShortageSummary(array $filters, int $total): string
    {
        return implode('   |   ', [
            'แผนก: '.($filters['dept'] ?: 'ทุกแผนก'),
            'สถานะ: ยังไม่ปิดงาน + ขาด semi/วัตถุดิบ',
            'พบ '.number_format($total).' รายการ',
        ]);
    }

    // Export Excel (.xls) — ตารางแบนราบ
    public function materialShortageExcel(Request $request)
    {
        ['rows' => $rows, 'total' => $total, 'filters' => $filters] = $this->buildMaterialShortageReport($request);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('รายงานการขาดวัตถุดิบ');

        // คอลัมน์ตามผังฟอร์ม Access เดิม (Revise / น้ำ / ส่งชั่งสี ยังไม่มีฟิลด์ใน DB → เว้นว่าง)
        // ── ซ่อนบางคอลัมน์ชั่วคราวตามที่ผู้ใช้สั่ง (03/09/2569): MACHINE No., IN PLAN, สถานะปัจจุบัน,
        //     SaleNo, Order No, LOT, ส่งชั่งสี, เริ่มผลิต, วันที่ส่ง QC, เวลาที่ส่ง QC, สถานะ QC
        //     เปิดคืน: ใช้ผังเต็ม 23 คอลัมน์ (A..W) ที่คอมเมนต์ไว้ + ปลดคอมเมนต์ setCellValue/สไตล์ที่คู่กัน
        // $headers = [
        //     '#', 'แผนก', 'เลขที่ใบแดง', 'MACHINE No.', 'IN PLAN', 'Revise', 'สถานะปัจจุบัน', 'ขาดวัตถุดิบ', 'ขาด semi', 'Cust Due',
        //     'Cust no', 'Cust Name', 'SaleNo', 'Order Date', 'Order No', 'PRODUCT NO',
        //     'LOT', 'น้ำหนัก', 'ส่งชั่งสี', 'เริ่มผลิต', 'วันที่ส่ง QC', 'เวลาที่ส่ง QC', 'สถานะ QC',
        // ];
        // $cols = ['A','B','C','D','E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S','T','U','V','W'];
        // $lastCol = 'W';
        // ── ซ่อนเพิ่มตามที่ผู้ใช้สั่ง (10/09/2569): Cust no, Order Date (สถานะปัจจุบันซ่อนอยู่แล้ว)
        //     เปิดคืน: เพิ่ม 'Cust no' หลัง 'Cust Due' และ 'Order Date' หลัง 'Cust Name' + เลื่อนคอลัมน์ตาม
        $headers = [
            '#', 'แผนก', 'เลขที่ใบแดง', 'Revise', 'ขาดวัตถุดิบ', 'ขาด semi', 'Cust Due',
            'Cust Name', 'PRODUCT NO', 'น้ำหนัก TP',
        ];
        $cols = [
            'A', 'B', 'C', 'D', 'E', 'F', 'G',
            'H', 'I', 'J',
        ];
        $lastCol = 'J';

        // หัวรายงาน
        $sheet->setCellValue('A1', 'รายงานการขาดวัตถุดิบ');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', $this->materialShortageSummary($filters, $total));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // แถวหัวตาราง
        $r = 4;
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i].$r, $h);
        }
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E9ECEF');
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getAlignment()->setWrapText(true);

        $rownum = 0;
        $r++;
        foreach ($rows as $it) {
            $custDue = $it->item_custwant ?: $it->header_custwant;
            $dept    = $it->item_company ?: $it->header_company;

            $sheet->setCellValue("A{$r}", ++$rownum);
            $sheet->setCellValue("B{$r}", $dept ?: '-');
            $sheet->setCellValueExplicit("C{$r}", $it->red_bill_code ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            // ── ซ่อนชั่วคราว (03/09/2569): MACHINE No. / IN PLAN / สถานะปัจจุบัน / SaleNo / Order No / LOT / ส่งชั่งสี / เริ่มผลิต / QC
            // $sheet->setCellValueExplicit("D{$r}", $it->machine_no ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);  // MACHINE No.
            // $sheet->setCellValue("E{$r}", $it->inplan ? \Carbon\Carbon::parse($it->inplan)->format('d/m/Y') : '-');  // IN PLAN
            $sheet->setCellValue("D{$r}", $it->senddate ? \Carbon\Carbon::parse($it->senddate)->format('d/m/Y') : '');  // Revise = senddate (กำหนดส่งทบทวน)
            // $sheet->setCellValue("G{$r}", $it->planning_status ?: '-');  // สถานะปัจจุบัน
            $sheet->setCellValue("E{$r}", $it->lack_pigment ?: '');  // ขาดวัตถุดิบ (tb_planning.shortage_remark) — 25/08/2569
            $sheet->setCellValue("F{$r}", $it->lack_semi ?: '');  // ขาด semi (itemno+semi_code+primary_color ของ semi)
            $sheet->setCellValue("G{$r}", $custDue ? \Carbon\Carbon::parse($custDue)->format('d/m/Y') : '-');  // Cust Due
            // $sheet->setCellValueExplicit("H{$r}", $it->custno ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);  // Cust no — ซ่อน (10/09/2569)
            $sheet->setCellValue("H{$r}", $it->cust_name ?: '-');  // Cust Name
            // $sheet->setCellValueExplicit("M{$r}", $it->saleno ?: '', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);  // SaleNo
            // $sheet->setCellValue("J{$r}", $it->order_date ? \Carbon\Carbon::parse($it->order_date)->format('d/m/Y') : '-');  // Order Date — ซ่อน (10/09/2569)
            // $sheet->setCellValueExplicit("O{$r}", $it->orderno ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);  // Order No
            $sheet->setCellValueExplicit("I{$r}", $it->itemno ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);  // PRODUCT NO
            // $sheet->setCellValue("Q{$r}", $it->lot ?: '-');  // LOT
            $sheet->setCellValue("J{$r}", $it->weight !== null ? number_format($it->weight, 2) : '-');  // น้ำหนัก TP (tb_planning.weight) — 09/11/2569 เดิม quantity
            // $sheet->setCellValue("S{$r}", '');  // ส่งชั่งสี (ยังไม่มีฟิลด์)
            // $sheet->setCellValue("T{$r}", $it->start_date ? \Carbon\Carbon::parse($it->start_date)->format('d/m/Y') : '');  // เริ่มผลิต
            // $sheet->setCellValue("U{$r}", $it->qc_date ? \Carbon\Carbon::parse($it->qc_date)->format('d/m/Y') : '');  // วันที่ส่ง QC
            // $sheet->setCellValue("V{$r}", $it->qc_time ? substr($it->qc_time, 0, 5) : '');  // เวลาที่ส่ง QC
            // $sheet->setCellValue("W{$r}", $it->qc_status ?: '');  // สถานะ QC
            $r++;
        }

        // $r ชี้แถวถัดจากข้อมูลสุดท้ายหลังลูป → แถวสุดท้าย = $r - 1 (ไม่มีข้อมูล = แถวหัว 4)
        $inplanLastRow = $r - 1;

        // พื้นน้ำเงินคอลัมน์ IN PLAN — ซ่อนชั่วคราว (03/09/2569) เพราะคอลัมน์ IN PLAN ถูกปิดไว้
        // $sheet->getStyle("E4:E{$inplanLastRow}")->getFill()
        //     ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        //     ->getStartColor()->setRGB('CFE2FF');
        // $sheet->getStyle("E4:E{$inplanLastRow}")->getFont()->getColor()->setRGB('084298');

        // พื้นแดงคอลัมน์ Cust Due (G) ทั้งหัวตารางและทุกแถวข้อมูล — ให้ตรงกับ Custwant บนเว็บ/PDF
        $sheet->getStyle("G4:G{$inplanLastRow}")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('F8D7DA');
        $sheet->getStyle("G4:G{$inplanLastRow}")->getFont()->getColor()->setRGB('842029');

        if ($total === 0) {
            $sheet->setCellValue("A{$r}", 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }

        foreach ($cols as $col) {
            // Cust Name (H) ลดขนาดเป็นความกว้างคงที่ (10/09/2569) — เดิม autosize ยืดตามชื่อลูกค้าที่ยาว
            if ($col === 'H') {
                $sheet->getColumnDimension($col)->setAutoSize(false);
                $sheet->getColumnDimension($col)->setWidth(22);
            } else {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }
        if ($total > 0) {
            $sheet->getStyle("H5:H{$inplanLastRow}")->getAlignment()->setWrapText(true);
        }

        $fileName = 'report-material-shortage-'.now()->format('Ymd-His').'.xls';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.ms-excel',
        ]);
    }

    // Export PDF — ตารางแบนราบ (A4-L)
    public function materialShortagePdf(Request $request)
    {
        ['rows' => $rows, 'total' => $total, 'filters' => $filters] = $this->buildMaterialShortageReport($request);

        $html = view('production-planning.report.partials.material-shortage-pdf', [
            'rows'    => $rows,
            'total'   => $total,
            'summary' => $this->materialShortageSummary($filters, $total),
        ])->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4-L',
            'margin_left'   => 6,
            'margin_right'  => 6,
            'margin_top'    => 8,
            'margin_bottom' => 8,
        ]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont   = true;
        $mpdf->SetFont('sarabun');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="report-material-shortage.pdf"',
        ]);
    }
    // ─────────────────────────────────────────────────────────────────────────
    //  รายงานการผลิตและสูญเสีย (สถิติสูญเสีย) — 10/11/2569 ตามที่ผู้ใช้สั่ง
    //
    //  แถว = tb_planning ที่มี "น้ำหนักที่ผลิตได้" (weight_produced > 0) กรองด้วย
    //  แผนก (COALESCE item → header) + ช่วงวันที่ผลิตเสร็จ (end_date — เปลี่ยนจาก inplan 10/11/2569 ตามที่ผู้ใช้สั่ง)
    //  สูญเสีย (กก.) = น้ำหนักผลิต (TP, tb_planning.weight) − นน.บรรจุได้ (weight_produced)
    //  สูญเสีย (%)   = สูญเสีย (กก.) ÷ น้ำหนักผลิต × 100  (ติดลบ = บรรจุได้มากกว่า TP)
    //  ตรงกับกระดาษเดิม: (115.12 − 111.70) ÷ 115.12 = 2.97%
    // ─────────────────────────────────────────────────────────────────────────
    public function productionLoss()
    {
        return view('production-planning.report.production-loss', [
            'departments' => $this->activeDepartments(),
        ]);
    }

    public function productionLossTable(Request $request)
    {
        return view('production-planning.report.partials.production-loss-table', $this->buildProductionLossReport($request));
    }

    // แปลงวันที่จาก request (Y-m-d หรือ d/m/Y) — ผิดรูปแบบ = null
    private function lossDate($value): ?string
    {
        $value = trim((string) $value);
        foreach (['Y-m-d', 'd/m/Y'] as $fmt) {
            $d = \DateTime::createFromFormat('!'.$fmt, $value);
            if ($d && $d->format($fmt) === $value) {
                return $d->format('Y-m-d');
            }
        }
        return null;
    }

    // query กลาง ใช้ร่วมทั้งจอ/Excel/PDF
    private function buildProductionLossReport(Request $request): array
    {
        $dept = trim((string) $request->get('dept'));
        $from = $this->lossDate($request->get('date_from'));
        $to   = $this->lossDate($request->get('date_to'));
        if ($from && $to && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $deptSql = "COALESCE(NULLIF(tb_planning.company, ''), tb_planning_header.company)";

        $rows = Planning::query()
            ->leftJoin('tb_planning_header', 'tb_planning_header.id', '=', 'tb_planning.planning_header_id')
            ->select([
                'tb_planning.id',
                'tb_planning.red_bill_code',
                'tb_planning.itemno',
                'tb_planning.lot',
                'tb_planning.machine_no',        // เลขที่เครื่องจักร (เพิ่ม 10/11/2569)
                'tb_planning.quantity',          // น้ำหนัก PO
                'tb_planning.weight',            // น้ำหนักผลิต (TP)
                'tb_planning.weight_produced',   // นน.บรรจุได้
                'tb_planning.inplan',
                'tb_planning.end_date',          // วันที่ผลิตเสร็จ
                'tb_planning.end_job',
                'tb_planning.senddate',          // วันที่กำหนดทบทวน (ค่าล่าสุด) — เพิ่ม 24/11/2569
                // Custwant: item → fallback header (แบบเดียวกับรายงานการขาดวัตถุดิบ) — เพิ่ม 24/11/2569
                \Illuminate\Support\Facades\DB::raw('COALESCE(tb_planning.custwant, tb_planning_header.custwant) as custwant'),
                'tb_planning_header.orderno',
                \Illuminate\Support\Facades\DB::raw($deptSql.' as dept'),
                // วันเวลาบรรจุล่าสุด + จำนวนครั้งที่บรรจุ (ตารางลูก tb_planning_packing)
                \Illuminate\Support\Facades\DB::raw('(SELECT MAX(pk.packing_datetime) FROM tb_planning_packing pk WHERE pk.planning_id = tb_planning.id) as pk_last'),
                \Illuminate\Support\Facades\DB::raw('(SELECT COUNT(*) FROM tb_planning_packing pk WHERE pk.planning_id = tb_planning.id AND pk.weight_packing > 0) as pk_count'),
            ])
            ->where('tb_planning.weight_produced', '>', 0)
            // เฉพาะงานที่จบงานแล้ว (บรรจุครบ) — ผู้ใช้สั่ง 10/11/2569 กันงานที่บรรจุยังไม่ครบดัน % สูญเสียสูงเกินจริง
            ->where('tb_planning.end_job', 'Y')
            ->when($dept !== '', fn ($q) => $q->whereRaw($deptSql.' = ?', [$dept]))
            ->when($from, fn ($q) => $q->where('tb_planning.end_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('tb_planning.end_date', '<=', $to))
            ->orderByRaw('tb_planning.end_date IS NULL, tb_planning.end_date ASC')
            ->orderBy('tb_planning_header.orderno')
            ->orderBy('tb_planning.id')
            ->get();

        $sumPo = $sumTp = $sumProduced = 0.0;
        $sumTpWithLoss = $sumProducedWithLoss = 0.0;
        foreach ($rows as $row) {
            $tp       = $row->weight !== null ? (float) $row->weight : null;
            $produced = (float) $row->weight_produced;

            $row->loss_kg  = ($tp !== null && $tp > 0) ? $tp - $produced : null;
            $row->loss_pct = $row->loss_kg !== null ? $row->loss_kg / $tp * 100 : null;

            $sumPo       += (float) $row->quantity;
            $sumTp       += (float) $tp;
            $sumProduced += $produced;
            if ($row->loss_kg !== null) {
                $sumTpWithLoss       += $tp;
                $sumProducedWithLoss += $produced;
            }
        }

        // % รวม = (TP รวม − บรรจุได้รวม) ÷ TP รวม — นับเฉพาะแถวที่มีน้ำหนัก TP (ถ่วงน้ำหนักตาม TP)
        $totalLossKg  = $sumTpWithLoss - $sumProducedWithLoss;
        $totalLossPct = $sumTpWithLoss > 0 ? $totalLossKg / $sumTpWithLoss * 100 : null;

        return [
            'rows'    => $rows,
            'total'   => $rows->count(),
            'sum'     => [
                'po'       => $sumPo,
                'tp'       => $sumTp,
                'produced' => $sumProduced,
                'loss_kg'  => $totalLossKg,
                'loss_pct' => $totalLossPct,
                'no_tp'    => $rows->whereNull('loss_kg')->count(),
            ],
            'filters' => ['dept' => $dept, 'from' => $from, 'to' => $to],
        ];
    }

    private function productionLossSummary(array $filters, int $total): string
    {
        $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '…';

        return implode('   |   ', [
            'แผนก: '.($filters['dept'] ?: 'ทุกแผนก'),
            'วันที่ผลิตเสร็จ: '.(($filters['from'] || $filters['to']) ? $fmt($filters['from']).' ถึง '.$fmt($filters['to']) : 'ทั้งหมด'),
            'เฉพาะงานที่จบงานแล้ว',
            'พบ '.number_format($total).' รายการ',
        ]);
    }

    public function productionLossPdf(Request $request)
    {
        $data = $this->buildProductionLossReport($request);
        $data['summary'] = $this->productionLossSummary($data['filters'], $data['total']);

        $html = view('production-planning.report.partials.production-loss-pdf', $data)->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A4-L',
            'margin_left' => 8, 'margin_right' => 8, 'margin_top' => 22, 'margin_bottom' => 8, 'margin_header' => 6,
        ]);
        $mpdf->setAutoTopMargin = 'stretch';  // หัวรายงาน (htmlpageheader) ซ้ำทุกหน้า — ยาวขึ้นแล้วไม่ทับตาราง
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont   = true;
        $mpdf->SetFont('sarabun');
        ini_set('pcre.backtrack_limit', '10000000');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="report-production-loss.pdf"',
        ]);
    }

    public function productionLossExcel(Request $request)
    {
        ['rows' => $rows, 'total' => $total, 'sum' => $sum, 'filters' => $filters] = $this->buildProductionLossReport($request);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('สถิติสูญเสีย');

        $headers = ['#', 'หน่วย', 'เลขที่ใบสั่ง', 'เลขที่ใบเบิก', 'รหัสสินค้า', 'Lot No.', 'เลขที่เครื่องจักร', 'น้ำหนัก PO', 'น้ำหนักผลิต (TP)',
            'นน.บรรจุได้', 'สูญเสีย (กก.)', 'สูญเสีย (%)', 'Custwant', 'SendDate', 'วันที่ผลิตเสร็จ', 'บรรจุล่าสุด', 'ครั้งที่บรรจุ'];
        $cols    = range('A', 'Q');
        $lastCol = 'Q';  // ตัด Inplan ออก + เพิ่มเลขที่เครื่องจักร (G) 10/11/2569 · เพิ่ม Custwant (M) / SendDate (N) 24/11/2569
        $str     = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
        $d       = fn ($v, $f = 'd/m/Y') => $v ? \Carbon\Carbon::parse($v)->format($f) : '';

        $sheet->setCellValue('A1', 'รายงานการผลิตและสูญเสีย');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', $this->productionLossSummary($filters, $total));
        $sheet->mergeCells("A2:{$lastCol}2");

        $r = 4;
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i].$r, $h);
        }
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('E9ECEF');

        $r++;
        $first = $r;
        foreach ($rows->values() as $i => $it) {
            $sheet->setCellValue("A{$r}", $i + 1);
            $sheet->setCellValue("B{$r}", $it->dept ?: '');
            $sheet->setCellValueExplicit("C{$r}", (string) $it->orderno, $str);
            $sheet->setCellValueExplicit("D{$r}", (string) $it->red_bill_code, $str);
            $sheet->setCellValueExplicit("E{$r}", (string) $it->itemno, $str);
            $sheet->setCellValueExplicit("F{$r}", (string) $it->lot, $str);
            $sheet->setCellValueExplicit("G{$r}", (string) $it->machine_no, $str);
            $sheet->setCellValue("H{$r}", $it->quantity !== null ? (float) $it->quantity : null);
            $sheet->setCellValue("I{$r}", $it->weight !== null ? (float) $it->weight : null);
            $sheet->setCellValue("J{$r}", (float) $it->weight_produced);
            $sheet->setCellValue("K{$r}", $it->loss_kg);
            $sheet->setCellValue("L{$r}", $it->loss_pct !== null ? $it->loss_pct / 100 : null);
            $sheet->setCellValue("M{$r}", $d($it->custwant));
            $sheet->setCellValue("N{$r}", $d($it->senddate));
            $sheet->setCellValue("O{$r}", $d($it->end_date));
            $sheet->setCellValue("P{$r}", $d($it->pk_last, 'd/m/Y H:i'));
            $sheet->setCellValue("Q{$r}", (int) $it->pk_count ?: '');
            $r++;
        }

        if ($total === 0) {
            $sheet->setCellValue("A{$r}", 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
        } else {
            $last = $r - 1;
            $sheet->getStyle("H{$first}:K{$last}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("L{$first}:L{$last}")->getNumberFormat()->setFormatCode('0.00%');
            // แถวรวม (% รวม ถ่วงน้ำหนักตาม TP)
            $sheet->setCellValue("G{$r}", 'รวม');
            $sheet->setCellValue("H{$r}", $sum['po']);
            $sheet->setCellValue("I{$r}", $sum['tp']);
            $sheet->setCellValue("J{$r}", $sum['produced']);
            $sheet->setCellValue("K{$r}", $sum['loss_kg']);
            $sheet->setCellValue("L{$r}", $sum['loss_pct'] !== null ? $sum['loss_pct'] / 100 : null);
            $sheet->getStyle("H{$r}:K{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle("L{$r}")->getNumberFormat()->setFormatCode('0.00%');
            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
        }

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save('php://output');
        }, 'report-production-loss-'.now()->format('Ymd-His').'.xls', [
            'Content-Type' => 'application/vnd.ms-excel',
        ]);
    }


    // ─────────────────────────────────────────────────────────────────────────
    //  รายงานผลิตตามพนักงาน (time-grid รายวัน) — 2026-08-11
    //
    //  รูปแบบตามฟอร์มกระดาษ "แผนและการผลิตจริง": 1 แถวกลุ่ม = 1 พนักงาน,
    //  คอลัมน์ = ช่วงเวลา 9 ช่อง (8-9 … 16-17, OT — ข้ามพักเที่ยง 12-13)
    //  ในแต่ละช่องมี รหัสสี / จำนวน / รหัสเครื่อง / วิธีการผลิต
    //
    //  แหล่งข้อมูล:
    //   - พนักงาน  → tb_planning.empno (→ emp.empname/empsur)
    //   - รหัสสี    → tb_planning.itemno   | จำนวน → tb_planning.quantity
    //   - เครื่อง   → tb_planning.machine_no
    //   - วิธี+เวลา → tb_planning_prod_method (method_name + start_time/end_time)
    //  งานที่ไม่ระบุพนักงาน (empno ว่าง) → รวมกลุ่ม "ไม่ระบุพนักงาน" ต่อท้ายสุด
    // ─────────────────────────────────────────────────────────────────────────
    public function employee()
    {
        return view('production-planning.report.employee', [
            'departments' => $this->activeDepartments(),
        ]);
    }

    // ตัวเลือกพนักงานของแผนกที่เลือก (dept = ชื่อแผนกตรงกับ emp.dept)
    public function employeeOptions(Request $request)
    {
        $dept = $request->get('dept');

        $employees = \App\Models\Emp::when(!empty($dept), fn ($q) => $q->where('dept', $dept))
            ->orderBy('empname', 'asc')
            ->get(['empno', 'empname', 'empsur'])
            ->map(fn ($e) => [
                'empno' => $e->empno,
                'label' => trim(($e->empname ?? '').' '.($e->empsur ?? '')) ?: $e->empno,
            ])
            ->values();

        return response()->json([
            'status'    => 200,
            'employees' => $employees,
        ]);
    }

    // ตาราง time-grid (AJAX)
    public function employeeTable(Request $request)
    {
        ['groups' => $groups, 'slots' => $slots, 'total' => $total] = $this->buildEmployeeReport($request);

        return view('production-planning.report.partials.employee-table', [
            'groups' => $groups,
            'slots'  => $slots,
            'total'  => $total,
        ]);
    }

    // นิยามช่วงเวลา (หน่วยเป็นนาทีจากเที่ยงคืน) — ข้ามพักเที่ยง 12:00-13:00
    private function timeSlots(): array
    {
        return [
            ['label' => '8:00-9:00',   'start' => 480,  'end' => 540],
            ['label' => '9:00-10:00',  'start' => 540,  'end' => 600],
            ['label' => '10:00-11:00', 'start' => 600,  'end' => 660],
            ['label' => '11:00-12:00', 'start' => 660,  'end' => 720],
            ['label' => '13:00-14:00', 'start' => 780,  'end' => 840],
            ['label' => '14:00-15:00', 'start' => 840,  'end' => 900],
            ['label' => '15:00-16:00', 'start' => 900,  'end' => 960],
            ['label' => '16:00-17:00', 'start' => 960,  'end' => 1020],
            ['label' => 'OT',          'start' => 1020, 'end' => 1440],
        ];
    }

    // แปลง "HH:MM[:SS]" → นาทีจากเที่ยงคืน (null ถ้าว่าง/รูปแบบผิด)
    private function timeToMin(?string $t): ?int
    {
        if (empty($t) || !preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
            return null;
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    // รวมค่าซ้ำ/ค่าว่างออก คืนเป็น array ของ string (ให้ view จัดรูปแบบเอง)
    private function uniqueValues(array $arr): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($v) => trim((string) $v), $arr),
            fn ($v) => $v !== ''
        )));
    }

    // สร้างข้อมูลรายงาน (query + จัดกลุ่มตามพนักงาน + วางลงกริดเวลา) ใช้ร่วมทั้งจอ/Excel/PDF
    private function buildEmployeeReport(Request $request): array
    {
        $company = $request->get('dept');   // ชื่อแผนก (ตรงกับ tb_planning.company)
        $empno   = $request->get('empno');
        $date    = $request->get('date') ?: now()->format('Y-m-d');

        // งานของวันนั้น: มีขั้นตอนผลิต work_date = วันนั้น หรือ inplan = วันนั้น
        $rows = Planning::query()
            ->leftJoin('emp', 'emp.empno', '=', 'tb_planning.empno')
            ->select([
                'tb_planning.id',
                'tb_planning.empno',
                'tb_planning.machine_no',
                'tb_planning.itemno',
                'tb_planning.quantity',
                'tb_planning.inplan',
                'tb_planning.senddate',   // วันที่กำหนดทบทวน (ค่าล่าสุด — ค่าเดิมอยู่ใน senddate_log) 09/11/2569
                'tb_planning.company',
                'tb_planning.start_time as p_start',
                'tb_planning.end_time as p_end',
                'emp.empname',
                'emp.empsur',
                'emp.dept as emp_dept',
            ])
            ->when(!empty($company), fn ($q) => $q->where('tb_planning.company', $company))
            ->when(!empty($empno), fn ($q) => $q->where('tb_planning.empno', $empno))
            ->where(function ($q) use ($date) {
                $q->whereDate('tb_planning.inplan', $date)
                  ->orWhereExists(function ($sub) use ($date) {
                      $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                          ->from('tb_planning_prod_method as pm2')
                          ->whereColumn('pm2.planning_id', 'tb_planning.id')
                          ->whereDate('pm2.work_date', $date);
                  });
            })
            ->get();

        // ขั้นตอนผลิตของวันนั้น (หรือ work_date ว่าง) สำหรับทุก planning id
        $ids = $rows->pluck('id')->all();
        $stepsByPlanning = collect();
        if (!empty($ids)) {
            $stepsByPlanning = \Illuminate\Support\Facades\DB::table('tb_planning_prod_method as pm')
                ->leftJoin('tb_prod_method as m', 'm.id', '=', 'pm.prod_method_id')
                ->whereIn('pm.planning_id', $ids)
                ->where(function ($q) use ($date) {
                    $q->whereDate('pm.work_date', $date)->orWhereNull('pm.work_date');
                })
                ->orderBy('pm.start_time')
                ->orderBy('pm.sort')
                ->get([
                    'pm.planning_id',
                    'pm.start_time',
                    'pm.end_time',
                    'pm.sort',
                    'm.name as method_name',
                ])
                ->groupBy('planning_id');
        }

        $slots = $this->timeSlots();

        $groups = $rows
            ->groupBy(fn ($r) => ($r->empno === null || $r->empno === '') ? '' : $r->empno)
            ->map(function ($items, $empno) use ($stepsByPlanning, $slots) {
                $first = $items->first();
                $name  = trim(($first->empname ?? '').' '.($first->empsur ?? ''));
                $label = $empno === '' ? 'ไม่ระบุพนักงาน' : ($name ?: $empno);

                // เตรียมเซลล์ว่างทั้ง 9 ช่อง
                $cells = [];
                foreach ($slots as $i => $s) {
                    $cells[$i] = ['color' => [], 'qty' => null, 'senddate' => [], 'machine' => [], 'method' => [], 'jobs' => []];
                }
                $unscheduled = [];

                foreach ($items as $job) {
                    $steps      = $stepsByPlanning->get($job->id, collect());
                    $placedCols = [];
                    // วันที่กำหนดทบทวน (senddate ล่าสุด) d/m/Y — 09/11/2569 ตามที่ผู้ใช้สั่ง
                    $sendText   = $job->senddate ? \Carbon\Carbon::parse($job->senddate)->format('d/m/Y') : '';

                    // 1) วางตามเวลาในแต่ละขั้นตอนผลิต
                    foreach ($steps as $st) {
                        $a = $this->timeToMin($st->start_time);
                        $b = $this->timeToMin($st->end_time);
                        if ($a === null || $b === null || $b <= $a) {
                            continue;
                        }
                        foreach ($slots as $i => $slot) {
                            if ($a < $slot['end'] && $b > $slot['start']) {
                                $cells[$i]['method'][]  = $st->method_name ?: '';
                                $cells[$i]['machine'][] = $job->machine_no ?: '';
                                $cells[$i]['color'][]   = $job->itemno ?: '';
                                $cells[$i]['jobs'][]    = $job->id;
                                $placedCols[]           = $i;
                            }
                        }
                    }

                    // 2) fallback: ใช้เวลาระดับงาน (planning.start_time/end_time)
                    if (empty($placedCols)) {
                        $a = $this->timeToMin($job->p_start);
                        $b = $this->timeToMin($job->p_end);
                        if ($a !== null && $b !== null && $b > $a) {
                            $methodNames = $this->uniqueValues($steps->pluck('method_name')->all());
                            foreach ($slots as $i => $slot) {
                                if ($a < $slot['end'] && $b > $slot['start']) {
                                    foreach ($methodNames as $mn) {
                                        $cells[$i]['method'][] = $mn;
                                    }
                                    $cells[$i]['machine'][] = $job->machine_no ?: '';
                                    $cells[$i]['color'][]   = $job->itemno ?: '';
                                    $cells[$i]['jobs'][]    = $job->id;
                                    $placedCols[]           = $i;
                                }
                            }
                        }
                    }

                    // 3) จำนวน: ใส่ในช่องแรกสุดที่งานนี้ครอบครอง
                    if (!empty($placedCols)) {
                        $fc = min($placedCols);
                        if ($cells[$fc]['qty'] === null && $job->quantity !== null) {
                            $cells[$fc]['qty'] = $job->quantity;
                        }
                        // วันที่กำหนดทบทวน: ช่องเดียวกับจำนวน (ช่องแรกของงาน)
                        if ($sendText !== '') {
                            $cells[$fc]['senddate'][] = $sendText;
                        }
                    } else {
                        // ไม่มีเวลาเลย → แยกไปแสดงเป็น "รายการไม่ระบุเวลา"
                        $unscheduled[] = [
                            'color'   => $job->itemno,
                            'qty'      => $job->quantity,
                            'senddate' => $sendText,
                            'machine'  => $job->machine_no,
                            'method'  => implode(', ', $this->uniqueValues($steps->pluck('method_name')->all())),
                        ];
                    }
                }

                // แปลง array ในเซลล์ให้เหลือค่าไม่ซ้ำ (view จัด <br> / \n เอง)
                foreach ($cells as $i => $c) {
                    $cells[$i]['color']   = $this->uniqueValues($c['color']);
                    $cells[$i]['senddate'] = $this->uniqueValues($c['senddate']);
                    $cells[$i]['machine'] = $this->uniqueValues($c['machine']);
                    $cells[$i]['method']  = $this->uniqueValues($c['method']);
                    $jobIds = array_values(array_unique($c['jobs']));
                    sort($jobIds);
                    $cells[$i]['jobs'] = $jobIds;
                }

                // ผสานเซลล์บรรทัด "จำนวน" + "วันที่กำหนดทบทวน" (09/11/2569 ตามที่ผู้ใช้สั่ง)
                // ช่องติดกันที่มีชุดงานเดียวกัน (ไม่ว่าง) = 1 เซลล์ (colspan) · ช่องว่าง/งานต่างกัน = เซลล์เดี่ยว
                // บรรทัดอื่น (รหัสสี/เครื่อง/วิธี) ยังแสดงแยกช่องเหมือนเดิม
                $merged = [];
                $n = count($cells);
                for ($i = 0; $i < $n; $i++) {
                    $len = 1;
                    if (!empty($cells[$i]['jobs'])) {
                        while ($i + $len < $n && $cells[$i + $len]['jobs'] === $cells[$i]['jobs']) {
                            $len++;
                        }
                    }
                    $qty  = null;
                    $send = [];
                    for ($k = $i; $k < $i + $len; $k++) {
                        if ($qty === null && $cells[$k]['qty'] !== null) {
                            $qty = $cells[$k]['qty'];
                        }
                        $send = array_merge($send, $cells[$k]['senddate']);
                    }
                    $merged[] = [
                        'col'      => $i,
                        'span'     => $len,
                        'qty'      => $qty,
                        'senddate' => $this->uniqueValues($send),
                    ];
                    $i += $len - 1;
                }

                return [
                    'empno'       => $empno,
                    'dept'        => trim((string) ($first->emp_dept ?? '')),
                    'label'       => $label,
                    'cells'       => $cells,
                    'merged'      => $merged,
                    'unscheduled' => $unscheduled,
                    'job_count'   => $items->count(),
                ];
            })
            // เรียงตาม รหัสแผนก (emp.dept) → รหัสพนักงาน จากน้อยไปมาก (26/10/2569 ตามที่ผู้ใช้สั่ง)
            // พนักงานที่ไม่มีแผนกต่อท้ายแผนกอื่น · กลุ่ม "ไม่ระบุพนักงาน" ไปท้ายสุด
            ->sort(function ($a, $b) {
                $byNoEmp = ($a['empno'] === '') <=> ($b['empno'] === '');
                if ($byNoEmp !== 0) {
                    return $byNoEmp;
                }
                $byNoDept = ($a['dept'] === '') <=> ($b['dept'] === '');
                if ($byNoDept !== 0) {
                    return $byNoDept;
                }

                return strnatcasecmp($a['dept'], $b['dept'])
                    ?: strnatcasecmp((string) $a['empno'], (string) $b['empno']);
            })
            ->values();

        return [
            'groups'  => $groups,
            'slots'   => $slots,
            'total'   => $rows->count(),
            'filters' => [
                'dept'  => $company,
                'empno' => $empno,
                'date'  => $date,
            ],
        ];
    }

    // ข้อความสรุปเงื่อนไขค้นหา (ใช้บนหัว Excel/PDF ของรายงานตามพนักงาน)
    private function employeeFilterSummary(array $filters, int $total): string
    {
        $parts = [];
        $parts[] = 'แผนก: '.($filters['dept'] ?: 'ทุกแผนก');

        if (!empty($filters['empno'])) {
            $parts[] = 'พนักงาน: '.$filters['empno'];
        }

        $d = $filters['date'] ? \Carbon\Carbon::parse($filters['date'])->format('d/m/Y') : '-';
        $parts[] = 'วันที่: '.$d;
        $parts[] = 'พบ '.number_format($total).' รายการ';

        return implode('   |   ', $parts);
    }

    // Export PDF — ฟอร์ม time-grid เหมือนกระดาษ (A4 แนวนอน)
    public function employeePdf(Request $request)
    {
        ['groups' => $groups, 'slots' => $slots, 'total' => $total, 'filters' => $filters] = $this->buildEmployeeReport($request);

        $html = view('production-planning.report.partials.employee-pdf', [
            'groups'  => $groups,
            'slots'   => $slots,
            'total'   => $total,
            'dept'    => $filters['dept'] ?: '',
            'date'    => $filters['date'],
            'summary' => $this->employeeFilterSummary($filters, $total),
        ])->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4-L',
            'margin_left'   => 6,
            'margin_right'  => 6,
            'margin_top'    => 8,
            'margin_bottom' => 8,
        ]);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont   = true;
        $mpdf->SetFont('sarabun');
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="report-employee.pdf"',
        ]);
    }

    // Export Excel (.xls) — คงรูปแบบ time-grid เหมือนบนหน้าจอ
    public function employeeExcel(Request $request)
    {
        ['groups' => $groups, 'slots' => $slots, 'total' => $total, 'filters' => $filters] = $this->buildEmployeeReport($request);

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('รายงานผลิตตามพนักงาน');

        // คอลัมน์: A = ป้ายกำกับแถว, B..J = ช่วงเวลา 9 ช่อง
        $cols    = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
        $lastCol = 'J';

        $sheet->setCellValue('A1', 'รายงานผลิตตามพนักงาน');
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A2', $this->employeeFilterSummary($filters, $total));
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // หัวตาราง (ช่วงเวลา)
        $r = 4;
        $sheet->setCellValue("A{$r}", '');
        foreach ($slots as $k => $slot) {
            $sheet->setCellValue($cols[$k + 1].$r, $slot['label']);
        }
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E9ECEF');
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        // หัวตาราง = เส้นกรอบปกติ
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getBorders()->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
            ->getColor()->setRGB('000000');
        $r++;

        $rowLabels = [
            'color'   => 'รหัสสี',
            'qty'      => 'จำนวน',
            'senddate' => 'วันที่กำหนดทบทวน',
            'machine'  => 'รหัสเครื่อง',
            'method'  => 'วิธีการผลิต',
        ];

        foreach ($groups as $group) {
            $blockStart = $r;
            // หัวกลุ่มพนักงาน — พื้นขาว ตัวอักษรน้ำเงิน
            $sheet->setCellValue("A{$r}", 'พนักงาน: '.$group['label'].'  ('.$group['job_count'].' รายการ)');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setBold(true)->getColor()->setRGB('1D4ED8');
            $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setRGB('FFFFFF');
            $r++;

            foreach ($rowLabels as $key => $label) {
                $sheet->setCellValue("A{$r}", $label);
                if ($key === 'qty' || $key === 'senddate') {
                    // ผสานเซลล์ตามช่วงของงานเดียวกัน ($group['merged']) — 09/11/2569
                    foreach ($group['merged'] as $mc) {
                        $val = $key === 'qty'
                            ? ($mc['qty'] !== null ? number_format($mc['qty'], 2).' KG' : '')
                            : implode("\n", $mc['senddate']);
                        $from = $cols[$mc['col'] + 1];
                        $sheet->setCellValueExplicit($from.$r, $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        if ($mc['span'] > 1) {
                            $sheet->mergeCells($from.$r.':'.$cols[$mc['col'] + $mc['span']].$r);
                            $sheet->getStyle($from.$r)->getAlignment()
                                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                        }
                    }
                } else {
                    foreach ($slots as $k => $slot) {
                        $val = implode("\n", $group['cells'][$k][$key]);
                        $sheet->setCellValueExplicit($cols[$k + 1].$r, $val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    }
                }
                $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getAlignment()->setWrapText(true)->setVertical(
                    \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP
                );
                $r++;
            }

            // 2 แถวเว้นว่างสำหรับเซ็นมือ
            foreach (['ผู้ทวนสอบ/เวลา', 'ผู้ผลิต'] as $label) {
                $sheet->setCellValue("A{$r}", $label);
                $r++;
            }

            // รายการไม่ระบุเวลา (ถ้ามี)
            if (!empty($group['unscheduled'])) {
                foreach ($group['unscheduled'] as $u) {
                    $txt = 'ไม่ระบุเวลา: รหัสสี '.($u['color'] ?: '-')
                        .' | จำนวน '.($u['qty'] !== null ? number_format($u['qty'], 2).' KG' : '-')
                        .' | กำหนดทบทวน '.($u['senddate'] ?: '-')
                        .' | เครื่อง '.($u['machine'] ?: '-')
                        .' | วิธี '.($u['method'] ?: '-');
                    $sheet->setCellValue("A{$r}", $txt);
                    $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
                    $sheet->getStyle("A{$r}")->getFont()->setItalic(true);
                    $r++;
                }
            }

            // เส้นกรอบบล็อกพนักงาน: กรอบนอก + แนวตั้ง = เส้นปกติ (คั่นระหว่างพนักงาน/ช่วงเวลา)
            //                        แนวนอนภายในบล็อก = เส้นบางๆ (hair)
            $blockEnd = $r - 1;
            $bd = $sheet->getStyle("A{$blockStart}:{$lastCol}{$blockEnd}")->getBorders();
            $bd->getOutline()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
                ->getColor()->setRGB('000000');
            $bd->getVertical()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
                ->getColor()->setRGB('000000');
            $bd->getHorizontal()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_HAIR)
                ->getColor()->setRGB('B5B5B5');

            $r++; // เว้น 1 แถวระหว่างพนักงาน
        }

        if ($total === 0) {
            $sheet->setCellValue("A{$r}", 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }

        $sheet->getColumnDimension('A')->setWidth(16);
        foreach (array_slice($cols, 1) as $col) {
            $sheet->getColumnDimension($col)->setWidth(14);
        }

        $fileName = 'report-employee-'.now()->format('Ymd-His').'.xls';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.ms-excel',
        ]);
    }
}
