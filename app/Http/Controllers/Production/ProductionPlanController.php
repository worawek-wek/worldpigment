<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;
use App\Models\PlanningHeader;
use App\Models\Planning;
use App\Models\SemiPigment;
use App\Models\Pigment;
use App\Models\Machine;
use App\Models\PlanningStatus;
use App\Models\Department;
use App\Models\Emp;
use App\Models\ProdMethod;
use App\Models\PlanningProdMethod;
use App\Models\PlanningPacking;
use App\Models\PlanningWarehouse;
use App\Models\PlanningSenddateLog;
use App\Services\HolidayService;
use App\Services\AccessControl;

class ProductionPlanController extends Controller
{
    /**
     * กันการสร้าง/แก้ไขแผนของ role ที่ดูได้อย่างเดียว (Emp::PLANNING_READONLY_ROLES) — 07/11/2569
     * คืน response 403 เมื่อไม่มีสิทธิ์ · null = ผ่าน
     */
    private function denyPlanningWrite()
    {
        if (!AccessControl::isPlanningReadOnly()) {
            return null;
        }

        return response()->json([
            "status"  => false,
            "message" => "สิทธิ์ของคุณดูแผนการผลิตได้อย่างเดียว ไม่สามารถสร้างหรือแก้ไขแผนได้",
        ], 403);
    }

    public function index()
    {
        $departments = Department::where('is_active', 'Y')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        // ตัวเลือกตัวกรองกะการผลิต = กะที่เปิดใช้งานใน master + ค่าที่มีอยู่จริงใน tb_planning (กะที่ถูกปิด/ลบไปแล้ว) (10/11/2569)
        // จัดกลุ่มตาม shift_group (เวลาปกติ / ล่วงเวลา) — ค่าใน tb_planning ที่ไม่อยู่ในกะที่เปิดใช้งาน ไปอยู่กลุ่ม "อื่น ๆ" (10/11/2569)
        $work_shift_groups = \App\Models\WorkShift::activeNamesByGroup();
        $known = collect($work_shift_groups)->flatten();
        $work_shift_others = Planning::whereNotNull('work_shift')->where('work_shift', '<>', '')
            ->distinct()->orderBy('work_shift')->pluck('work_shift')
            ->reject(fn ($name) => $known->contains($name))->values();

        return view('production-planning.planning.index', [
            'departments' => $departments,
            'work_shift_groups' => $work_shift_groups,
            'work_shift_others' => $work_shift_others,
            // วันหยุด (tb_holiday ที่เปิดใช้งาน) + วันหยุดประจำสัปดาห์ — ให้ JS เตือนตอนเลือกวันหยุด
            // ในช่องวันที่ของ modal "สร้างแผน (Semi)" ที่อยู่บนหน้านี้ (เปิดได้โดยไม่ต้องเปิดฟอร์มแก้ไข Item ก่อน)
            'holidays'    => HolidayService::activeMap(),
            'weekly_off'  => HolidayService::weeklyOff(),
            // role Sale / MK Admin = ซ่อนปุ่ม "สร้างแผน" (07/11/2569)
            'planning_read_only' => AccessControl::isPlanningReadOnly(),
        ]);
    }

    public function datatable()
    {
        $data = $this->dataQuery();
        $readOnly = AccessControl::isPlanningReadOnly();

        $response = DataTables::of($data)
            // # ใช้ DT_RowIndex จาก addIndexColumn() — เรียงตามลำดับที่แสดงจริง (รองรับ sort + pagination)
            ->addIndexColumn()
            // แผนกจริงของ item: ใช้ของ item ก่อน ถ้าว่างจึง fallback ไปที่ header
            ->editColumn('company', fn ($row) => $row->company ?: $row->header_company)
            // Inplan: แสดงวันที่ แล้วขึ้นบรรทัดใหม่แสดงกะการผลิต (work_shift) ถ้ามี — เช่น "ปกติ A" (ชื่อจาก master tb_work_shift, 10/11/2569)
            ->editColumn('inplan', function ($row) {
                $date = $row->inplan ? \Carbon\Carbon::parse($row->inplan)->format('d/m/Y') : '-';
                if (!empty($row->work_shift)) {
                    $date .= '<br><span class="badge bg-label-info">'.e($row->work_shift).'</span>';
                }
                return $date;
            })
            // ค่าดิบของ inplan ให้ attachShortages() ใช้ตัดสิน (มี Inplan แล้ว = ไม่แสดงแถบเหลือง, 21/12/2569)
            ->addColumn('inplan_raw', fn ($row) => $row->inplan)
            ->editColumn('custwant', fn ($row) => $row->custwant ? \Carbon\Carbon::parse($row->custwant)->format('d/m/Y') : '-')
            // 12/11/2569: วันที่กำหนดทบทวนล่าสุด (ค่าเดิมอยู่ใน senddate_log)
            ->editColumn('senddate', fn ($row) => $row->senddate ? \Carbon\Carbon::parse($row->senddate)->format('d/m/Y') : '-')
            // วันเวลาที่บรรจุเสร็จ — จากตารางลูก tb_planning_packing: แสดงวันเวลาล่าสุด + "(N รายการ)" เมื่อมีหลายแถว
            // ใช้ addColumn คีย์ใหม่ (packing_display) ไม่ผูกกับคอลัมน์เดิม packing_datetie จึงไม่ชนตอน drop
            ->addColumn('packing_display', function ($row) {
                if (!$row->pk_last) {
                    return '-';
                }
                $text = \Carbon\Carbon::parse($row->pk_last)->format('d/m/Y H:i');
                if (($row->pk_count ?? 0) > 1) {
                    $text .= ' <span class="badge bg-label-secondary">'.((int) $row->pk_count).' รายการ</span>';
                }
                return $text;
            })
            // นน.ผลิตได้รวม (21/10/2569): ค่าจากช่อง "น้ำหนักที่ผลิตได้ (Weight Produced)" = tb_planning.weight_produced
            ->editColumn('weight_produced', fn ($row) => $row->weight_produced !== null && $row->weight_produced !== ''
                ? number_format((float) $row->weight_produced, 2)
                : '-')
            // ส่งคืนเม็ด Resin / เลขที่ใบส่ง (24/11/2569) — ว่าง = แสดง - · ไม่อยู่ใน rawColumns ⇒ Yajra escape ให้เอง
            ->editColumn('resin_return', fn ($row) => ($row->resin_return ?? '') !== '' ? $row->resin_return : '-')
            ->editColumn('delivery_no', fn ($row) => ($row->delivery_no ?? '') !== '' ? $row->delivery_no : '-')
            // เลขที่ใบเบิก: ดึงจาก red_bill_code (ว่าง = แสดง -)
            ->addColumn('red_bill_code', fn ($row) => $row->red_bill_code ?: '-')
            // สถานะภายใน: สถานะของ planning item แถวนี้เอง (planning_status ของแถว)
            // ไม่รวมสถานะของ item อื่นใน header เดียวกัน — item ที่ยังไม่มีสถานะ (เช่น R1/R2 ที่ปิดงานแล้ว)
            // ต้องแสดงเป็นว่าง ไม่ใช่ดึงสถานะของ item อื่น (เช่น R3) มาโชว์
            ->addColumn('inner_status', function ($row) {
                $text = ($row->planning_status !== null && $row->planning_status !== '')
                    ? e($row->planning_status)
                    : '-';

                // บรรทัดที่ 2: สถานะปิดงานของ item แถวนี้ (อ้างอิงคอลัมน์ end_job) — รูปแบบเดียวกับ badge กะ ใน Inplan
                $end_job_badge = ($row->end_job ?? 'N') === 'Y'
                    ? '<span class="badge bg-label-success">ปิดงาน</span>'
                    : '<span class="badge bg-label-warning">ยังไม่ปิดงาน</span>';

                return $text.'<br>'.$end_job_badge;
            })
            ->addColumn('btnedit', function($row) use ($readOnly) {
                $btn_view = '<button class="btn btn-sm btn-icon btn-info me-2 btn_view" data-planning_id="'.$row->id.'" title ="ลบ">
                    <i class="ti ti-eye text-white ti-sm"></i>
                </button>';
                $btn_edit = '<button class="btn btn-sm btn-icon btn-warning me-2 btn_edit" data-planning_id="'.$row->id.'" title ="แก้ไข">
                    <i class="ti ti-pencil text-white ti-sm"></i>
                </button>';

                // role Sale / MK Admin ดูได้อย่างเดียว — ไม่มีปุ่มแก้ไข (07/11/2569)
                if ($readOnly) {
                    return "";
                }

                // return $btn_view.$btn_edit;
                return $btn_edit;
            })
            // sort คอลัมน์แผนก = ตามแผนกจริงของ item (COALESCE item→header) ให้ตรงกับที่แสดง
            ->orderColumn('company', 'COALESCE(tb_planning.company, tb_planning_header.company) $1')
            // sort คอลัมน์วันเวลาบรรจุเสร็จ = ตามวันเวลาบรรจุล่าสุด (subquery เดียวกับที่ใช้แสดง pk_last)
            ->orderColumn('packing_display', '(SELECT MAX(packing_datetime) FROM tb_planning_packing WHERE tb_planning_packing.planning_id = tb_planning.id) $1')
            ->rawColumns(['inplan', 'inner_status', 'packing_display', 'btnedit']) // 👈 บอกให้ column นี้ render HTML
            ->make(true);

        return $this->attachShortages($response);
    }

    /**
     * แถบเตือน "ขาด Semi / ขาดวัตถุดิบ" ใต้แถวรายการ (21/12/2569 ตามที่ผู้ใช้สั่ง — แบบเดียวกับหน้า Order Plan)
     * เฉพาะรายการที่ยังไม่จบงาน (end_job != 'Y' รวม NULL) · ขาดวัตถุดิบ = tb_planning.shortage_remark
     * ขาด Semi = คำขอตาม OrderPlanController::semiShortageQuery() — ดึงทั้งหน้าใน query เดียว (ไม่ยิงต่อแถว)
     * แนบคอลัมน์ shortage = [{label, material, semi}] ให้ drawCallback ฝั่งจอ (ว่าง = ไม่มีแถบ)
     */
    private function attachShortages($response)
    {
        $payload = $response->getData(true);
        $rows = $payload['data'] ?? [];

        // ยังไม่จบงาน และยังไม่มีวันที่ Inplan (21/12/2569 ตามที่ผู้ใช้สั่ง — มี Inplan แล้ว = ไม่ต้องเตือน)
        // inplan ในแถวถูก editColumn เป็นข้อความแสดงผลแล้ว ⇒ ใช้ค่าดิบจาก addColumn('inplan_raw')
        $isOpen = fn ($r) => ($r['end_job'] ?? 'N') !== 'Y' && empty($r['inplan_raw']);
        $openIds = collect($rows)->filter($isOpen)->pluck('id')->filter()->values();

        $semiByPlanning = $openIds->isEmpty() ? collect() : OrderPlanController::semiShortageQuery()
            ->whereIn('s.planning_id', $openIds)
            ->orderBy('s.id')
            ->get(['s.planning_id', 's.itemno', 's.weight_production', 's.status'])
            ->groupBy('planning_id');

        $statusText = [
            SemiPigment::STATUS_REQUEST  => 'รออนุมัติ',
            SemiPigment::STATUS_APPROVED => 'อนุมัติแล้ว',
        ];

        foreach ($rows as $i => $row) {
            $lines = [];
            if ($isOpen($row)) {
                $material = trim((string) ($row['shortage_remark'] ?? ''));
                // 1 คำขอ = "Semi No. / เพื่อผลิตสินค้า จำนวนที่ขอผลิต 195.00 (สถานะ)" ตามภาพที่ผู้ใช้ส่งมา
                // (Semi No. = tb_semi_pigment.itemno · เพื่อผลิตสินค้า = itemno ของรายการแถวนี้) · หลายคำขอคั่นด้วย " / "
                $jobItem = trim((string) ($row['itemno'] ?? ''));
                $semi = collect($semiByPlanning->get($row['id'] ?? 0, []))
                    ->map(function ($s) use ($jobItem, $statusText) {
                        $text = collect([trim((string) $s->itemno), $jobItem])->filter()->implode(' / ');
                        if ($s->weight_production !== null && $s->weight_production !== '') {
                            $text .= ' จำนวนที่ขอผลิต ' . number_format((float) $s->weight_production, 2);
                        }

                        return trim($text . ' (' . ($statusText[$s->status] ?? $s->status) . ')');
                    })
                    ->unique()
                    ->implode(' / ');
                if ($material !== '' || $semi !== '') {
                    $label = trim((string) ($row['red_bill_code'] ?? ''));
                    $lines[] = ['label' => $label === '-' ? '' : $label, 'material' => $material, 'semi' => $semi];
                }
            }
            $rows[$i]['shortage'] = $lines;
        }

        $payload['data'] = $rows;

        return $response->setData($payload);
    }

    public function dataQuery()
    {
        $search = request('search');
        $company = request('company');
        $planning_status = request('planning_status');

        // สถานะปิดงาน (end_job): 'all' = ทั้งหมด (ไม่กรอง), 'Y' = ปิดงาน, 'N' = ยังไม่ปิดงาน
        // ค่าอื่น/ไม่ได้ส่งมา = ใช้ค่าเริ่มต้น 'N' (ยังไม่ปิดงาน)
        $end_job = request('end_job', 'N');
        $end_job = in_array($end_job, ['all', 'Y', 'N'], true) ? $end_job : 'N';

        // ค้นหาช่วงวันที่: เลือกฟิลด์ได้เฉพาะ inplan / custwant / senddate (whitelist กัน SQL injection ที่ชื่อคอลัมน์)
        // senddate = วันที่กำหนดทบทวน ค่าล่าสุด — เพิ่ม 12/11/2569
        $date_field = request('date_field');
        $date_field = in_array($date_field, ['inplan', 'custwant', 'senddate'], true) ? $date_field : 'inplan';
        $date_start = request('date_start');
        $date_end   = request('date_end');

        // ค้นหาตามวันเวลาบรรจุเสร็จ (แยกเป็นแถวของตัวเอง): ระบุวันที่บรรจุ + ช่วงเวลาเริ่ม–สิ้นสุดในวันนั้น
        $packing_date       = request('packing_date');
        $packing_time_start = request('packing_time_start');
        $packing_time_end   = request('packing_time_end');
        $has_packing_filter = !empty($packing_date);

        $data = Planning::
            leftJoin('tb_planning_header', 'tb_planning_header.id', '=', 'tb_planning.planning_header_id')
            ->select([
                'tb_planning.*', // มีคอลัมน์ company (ของ item) อยู่แล้ว
                // แผนกของ header ดึงมาเป็นชื่อแยก (header_company) กันชนกับ tb_planning.company
                // เมื่อ Yajra ห่อ query เป็น subquery นับจำนวนแถว MySQL ห้ามมีชื่อคอลัมน์ซ้ำใน derived table
                'tb_planning_header.company as header_company',
                'tb_planning_header.orderno as orderno',
                'tb_planning_header.planning_code as planning_code',
                'tb_planning_header.mdate as header_mdate',
                // การบรรจุย้ายไปตารางลูก (tb_planning_packing) — สรุปมาแสดงเป็นค่าเดียว:
                //   pk_last  = วันเวลาบรรจุล่าสุด · pk_count = จำนวนแถวบรรจุ (ใช้ต่อท้าย "(N รายการ)")
                // ⚠ ใช้ alias คนละชื่อกับคอลัมน์เดิม (packing_datetie) เพื่อกันชื่อชนกับ tb_planning.* ตอน Yajra
                //   ห่อ query เป็น derived table (error 1060 Duplicate column) — โค้ดจึงทำงานได้ทั้งก่อน/หลัง drop คอลัมน์เดิม
                DB::raw('(SELECT MAX(packing_datetime) FROM tb_planning_packing WHERE tb_planning_packing.planning_id = tb_planning.id) as pk_last'),
                DB::raw('(SELECT COUNT(*) FROM tb_planning_packing WHERE tb_planning_packing.planning_id = tb_planning.id) as pk_count'),
                // 16/12/2569: น้ำหนักบรรจุรวมทุกแถว (ใช้ใน PDF) — ไม่มีแถวบรรจุ = NULL
                DB::raw('(SELECT SUM(weight_packing) FROM tb_planning_packing WHERE tb_planning_packing.planning_id = tb_planning.id) as pk_weight'),
            ])
            ->when(!empty($search), function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('tb_planning.machine_no', 'LIKE', '%'.$search.'%')
                        ->orWhere('tb_planning.itemno', 'LIKE', '%'.$search.'%')
                        // เลขที่ใบเบิกออกใบแดง (Red Bill)
                        ->orWhere('tb_planning.red_bill_code', 'LIKE', '%'.$search.'%')
                        ->orWhere('tb_planning_header.orderno', 'LIKE', '%'.$search.'%')
                        ->orWhere('tb_planning_header.planning_code', 'LIKE', '%'.$search.'%')
                        ->orWhere('tb_planning_header.custno', 'LIKE', '%'.$search.'%')
                        // ค้นหาจากพนักงานผู้รับผิดชอบ: รหัสพนักงาน หรือ ชื่อ/นามสกุล (ตาราง emp อ้างด้วย tb_planning.empno)
                        ->orWhere('tb_planning.empno', 'LIKE', '%'.$search.'%')
                        ->orWhereExists(function ($sub) use ($search) {
                            $sub->select(DB::raw(1))->from('emp')
                                ->whereColumn('emp.empno', 'tb_planning.empno')
                                ->where(function ($q) use ($search) {
                                    $q->where('emp.empname', 'LIKE', '%'.$search.'%')
                                        ->orWhere('emp.empsur', 'LIKE', '%'.$search.'%')
                                        // รองรับการพิมพ์ "ชื่อ นามสกุล" ติดกันเป็นข้อความเดียว
                                        ->orWhereRaw("CONCAT(emp.empname, ' ', emp.empsur) LIKE ?", ['%'.$search.'%']);
                                });
                        });
                });
            })
             ->when(!empty($company), function ($query) use ($company) {
                // กรองด้วยแผนกจริงของ item (item ก่อน แล้ว fallback header)
                $query->whereRaw('COALESCE(tb_planning.company, tb_planning_header.company) = ?', [$company]);
            })
            // กรองด้วยสถานะการวางแผน — สถานะผูกกับแผนก (ค่าที่ส่งมาเป็นชื่อสถานะของแผนกที่เลือก)
            ->when(!empty($planning_status), function ($query) use ($planning_status) {
                $query->where('tb_planning.planning_status', $planning_status);
            })
            // กรองด้วยกะการผลิต (tb_planning.work_shift เก็บชื่อกะ, 10/11/2569) — '__none' = ยังไม่ระบุกะ
            ->when(request('work_shift') === '__none', function ($query) {
                $query->where(function ($q) {
                    $q->whereNull('tb_planning.work_shift')->orWhere('tb_planning.work_shift', '');
                });
            })
            // '__group:<shift_group>' = ทั้งกลุ่ม (เวลาปกติ / ล่วงเวลา) — ชื่อกะทุกตัวของกลุ่มใน master รวมที่ปิดใช้งาน (10/11/2569)
            ->when(str_starts_with((string) request('work_shift'), '__group:'), function ($query) {
                $group = substr(request('work_shift'), strlen('__group:'));
                $query->whereIn('tb_planning.work_shift', \App\Models\WorkShift::namesInGroup($group)->all() ?: ['__no_match__']);
            })
            ->when(!in_array(request('work_shift'), [null, '', '__none'], true)
                && !str_starts_with((string) request('work_shift'), '__group:'), function ($query) {
                $query->where('tb_planning.work_shift', request('work_shift'));
            })
            // กรองด้วยสถานะปิดงาน — 'ยังไม่ปิดงาน' นับรวมค่า NULL/ว่าง ด้วย
            ->when($end_job === 'Y', function ($query) {
                $query->where('tb_planning.end_job', 'Y');
            })
            ->when($end_job === 'N', function ($query) {
                $query->where(function ($query) {
                    $query->where('tb_planning.end_job', '!=', 'Y')
                        ->orWhereNull('tb_planning.end_job');
                });
            })
            // เฉพาะรายการที่ขาด Semi / วัตถุดิบ (21/12/2569 ตามที่ผู้ใช้สั่ง) — เกณฑ์เดียวกับแถบเตือนใน attachShortages():
            // ยังไม่จบงาน และ (shortage_remark ไม่ว่าง หรือมีคำขอ semi ตาม OrderPlanController::semiShortageQuery())
            ->when(request('shortage') === 'Y', function ($query) {
                $query->where(function ($q) {
                    $q->where('tb_planning.end_job', '!=', 'Y')->orWhereNull('tb_planning.end_job');
                })
                // มีวันที่ Inplan แล้ว = ไม่นับว่าขาด (21/12/2569 ตามที่ผู้ใช้สั่ง)
                ->whereNull('tb_planning.inplan')
                ->where(function ($q) {
                    $q->whereRaw("TRIM(IFNULL(tb_planning.shortage_remark, '')) <> ''")
                        ->orWhereExists(function ($sub) {
                            $sub->select(DB::raw(1))
                                ->from('tb_semi_pigment as s')
                                ->leftJoin('tb_planning_header as ph', 'ph.id', '=', 's.planning_header_id')
                                ->whereColumn('s.planning_id', 'tb_planning.id')
                                ->where('s.type', 'semi')
                                ->whereIn('s.status', [SemiPigment::STATUS_REQUEST, SemiPigment::STATUS_APPROVED])
                                ->where(function ($w) {
                                    $w->where('ph.end_order', '!=', 'Y')->orWhereNull('ph.end_order');
                                });
                        });
                });
            })
            // กรองช่วงวันที่ตามฟิลด์ที่เลือก (inplan / custwant) — ระบุด้านเดียวหรือทั้งช่วงก็ได้
            ->when(!empty($date_start), function ($query) use ($date_field, $date_start) {
                $query->whereDate('tb_planning.'.$date_field, '>=', $date_start);
            })
            ->when(!empty($date_end), function ($query) use ($date_field, $date_end) {
                $query->whereDate('tb_planning.'.$date_field, '<=', $date_end);
            })
            // กรองตามวันเวลาบรรจุเสร็จ (จากตารางลูก tb_planning_packing): มีแถวบรรจุที่ตรงวันที่เลือก
            //   และถ้าระบุช่วงเวลาก็กรองตามเวลาในวันนั้น (whereExists กับตารางลูก)
            ->when($has_packing_filter, function ($query) use ($packing_date, $packing_time_start, $packing_time_end) {
                $query->whereExists(function ($sub) use ($packing_date, $packing_time_start, $packing_time_end) {
                    $sub->select(DB::raw(1))->from('tb_planning_packing')
                        ->whereColumn('tb_planning_packing.planning_id', 'tb_planning.id')
                        ->whereDate('tb_planning_packing.packing_datetime', '=', $packing_date);
                    if (!empty($packing_time_start)) {
                        $sub->whereTime('tb_planning_packing.packing_datetime', '>=', $packing_time_start);
                    }
                    if (!empty($packing_time_end)) {
                        $sub->whereTime('tb_planning_packing.packing_datetime', '<=', $packing_time_end);
                    }
                });
            })
            // ลำดับเริ่มต้น (เฉพาะเมื่อผู้ใช้ยังไม่คลิก sort หัวคอลัมน์ = ไม่มี order[] จาก DataTables):
            //   ปกติเรียงตาม id ล่าสุด; ถ้าค้นตามวันเวลาบรรจุเสร็จให้เรียงตามวันเวลาบรรจุล่าสุดก่อน แล้วตามด้วย id
            // เมื่อผู้ใช้คลิก sort (มี order[]) → ปล่อยให้ Yajra จัดการ ไม่ใส่ default ทับ (ไม่งั้น sort ไม่มีผล)
            ->when(empty(request('order')), function ($query) use ($has_packing_filter) {
                if ($has_packing_filter) {
                    $query->orderByRaw('(SELECT MAX(packing_datetime) FROM tb_planning_packing WHERE tb_planning_packing.planning_id = tb_planning.id) desc');
                }
                $query->orderBy('tb_planning.id', 'desc');
            });

        // $data = $data->get();
        // foreach($data as $value){
        //     dd($value->planning_header);
        // }

        return $data;
    }

    // ประกอบข้อมูลสำหรับ export (Excel/PDF) — ดึงตาม dataQuery() (เงื่อนไขค้นหาชุดเดียวกับตาราง)
    // แล้วเติมค่าที่คำนวณฝั่ง PHP ให้ตรงกับที่ datatable() แสดง: company จริง (item→header) และ inner_status
    // ไม่ส่ง order[] มา จึงเรียงตาม default ของ dataQuery() (id ล่าสุด / packing เมื่อกรอง)
    // 16/12/2569: public + รับ query ที่เติมเงื่อนไขแล้วได้ — หน้าแผนการผลิต Order ใช้ออก PDF ผังเดียวกัน (เฉพาะรายการของ Order)
    public function buildReportRows($query = null)
    {
        $rows = ($query ?? $this->dataQuery())->get();

        foreach ($rows as $row) {
            // แผนกจริง: ของ item ก่อน ถ้าว่างจึง fallback ไปที่ header
            $row->company_display = $row->company ?: $row->header_company;

            // สถานะภายใน: สถานะของ item แถวนี้เอง (ไม่รวมของ item อื่นใน header เดียวกัน)
            $row->inner_status_text = ($row->planning_status !== null && $row->planning_status !== '')
                ? $row->planning_status
                : '-';
            $row->end_job_label = ($row->end_job ?? 'N') === 'Y' ? 'ปิดงาน' : 'ยังไม่ปิดงาน';
        }

        // เกรดเข้าคลัง (tb_planning_warehouse.warehouse_grade, 18/12/2569 ตามที่ผู้ใช้สั่ง)
        //   หลายแถวเข้าคลัง = เกรดไม่ซ้ำ เรียงตามลำดับแถว คั่นด้วย ", " · ไม่มี = '' (แสดง -)
        //   ดึงครั้งเดียวทั้งรายงาน (ไม่ใส่ใน dataQuery เพราะตารางเว็บไม่ได้ใช้)
        $gradeMap = [];
        if ($rows->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasColumn('tb_planning_warehouse', 'warehouse_grade')) {
            foreach ($rows->pluck('id')->filter()->unique()->chunk(1000) as $ids) {
                $grades = DB::table('tb_planning_warehouse')
                    ->whereIn('planning_id', $ids->all())
                    ->whereNotNull('warehouse_grade')->where('warehouse_grade', '<>', '')
                    ->orderBy('planning_id')->orderBy('sort')->orderBy('id')
                    ->get(['planning_id', 'warehouse_grade']);
                foreach ($grades as $g) {
                    $gradeMap[$g->planning_id][$g->warehouse_grade] = true;
                }
            }
        }
        foreach ($rows as $row) {
            $row->wh_grade_text = implode(', ', array_keys($gradeMap[$row->id] ?? []));
        }

        return $rows;
    }

    // ป้ายชื่อคอลัมน์สำหรับไฟล์ export (ใช้ร่วม Excel/PDF)
    public function reportHeaders(): array
    {
        return [
            '#', 'Orderno', 'เลขที่ใบเบิก', 'Company', 'Inplan',
            'SendDate', // วันที่กำหนดทบทวนล่าสุด (tb_planning.senddate) — 12/11/2569 ตามที่ผู้ใช้สั่ง
            'Custwant',
            // 'Quantity' (tb_planning.quantity = น้ำหนัก PO) → น้ำหนัก TP (tb_planning.weight) — 09/11/2569 ตามที่ผู้ใช้สั่ง
            'วันเวลาบรรจุเสร็จ',
            'น้ำหนักบรรจุ', // ผลรวม tb_planning_packing.weight_packing (pk_weight) — 16/12/2569 ตามที่ผู้ใช้สั่ง
            'เกรดเข้าคลัง', // tb_planning_warehouse.warehouse_grade (wh_grade_text) — 18/12/2569 ตามที่ผู้ใช้สั่ง
            'Itemno',
            'Lot', // tb_planning.lot — 16/12/2569 ตามที่ผู้ใช้สั่ง
            'น้ำหนัก TP', 'MachineNo',
            'นน.ผลิตได้รวม', // tb_planning.weight_produced — ก่อนสถานะ ให้ตรงกับตารางเว็บ (15/12/2569 ตามที่ผู้ใช้สั่ง)
            'สถานะภายใน',
            'ส่งคืนเม็ด Resin', 'เลขที่ใบส่ง', // tb_planning.resin_return / delivery_no — 24/11/2569
        ];
    }

    public function excel(Request $request)
    {
        return $this->reportExcelResponse($this->buildReportRows(), 'รายงานวางแผนการผลิต', 'planning');
    }

    /**
     * ออก Excel ผังรายงานวางแผนการผลิต (18 คอลัมน์ — + เกรดเข้าคลัง 18/12/2569) จากแถวที่ประกอบด้วย buildReportRows()
     * ใช้ร่วมกับ OrderPlanController::excel() (16/12/2569) · $filePrefix = ชื่อไฟล์ก่อนวันเวลา
     */
    public function reportExcelResponse($rows, string $title, string $filePrefix, string $subtitle = '')
    {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('วางแผนการผลิต');

        $headers = $this->reportHeaders();
        // 16/12/2569: + น้ำหนักบรรจุ (I) + Lot (K) — คอลัมน์หลังจากนั้นเลื่อน 2 ช่อง (ถึง Q)
        // 18/12/2569: + เกรดเข้าคลัง (J) — Itemno ไปจนท้ายเลื่อน 1 ช่อง (ถึง R)
        $cols    = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'];
        $lastCol = 'R';

        // หัวรายงาน
        $sheet->setCellValue('A1', $title);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        // 18/12/2569: เงื่อนไขการค้นหา (ส่งมาจาก Order Plan) — แถว 2 ตัวเล็กสีเทา
        if ($subtitle !== '') {
            $sheet->setCellValue('A2', $subtitle);
            $sheet->mergeCells("A2:{$lastCol}2");
            $sheet->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB('555555');
            $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        }

        // แถวหัวตาราง
        $r = 3;
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i].$r, $h);
        }
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFont()->setBold(true);
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setRGB('E9ECEF');
        $sheet->getStyle("A{$r}:{$lastCol}{$r}")->getAlignment()->setWrapText(true);
        // Inplan (E) พื้นน้ำเงิน, Custwant (G) พื้นแดง — F = SendDate (12/11/2569) — ให้เหมือนฝั่งเว็บ
        $sheet->getStyle("E{$r}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('CFE2FF');
        $sheet->getStyle("E{$r}")->getFont()->getColor()->setRGB('084298');
        $sheet->getStyle("G{$r}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8D7DA');
        $sheet->getStyle("G{$r}")->getFont()->getColor()->setRGB('842029');

        $rownum = 0;
        $r++;
        foreach ($rows as $row) {
            $inplan   = $row->inplan ? \Carbon\Carbon::parse($row->inplan)->format('d/m/Y') : '-';
            if (!empty($row->work_shift)) {
                $inplan .= ' ('.$row->work_shift.')';
            }
            $custwant = $row->custwant ? \Carbon\Carbon::parse($row->custwant)->format('d/m/Y') : '-';
            $senddate = $row->senddate ? \Carbon\Carbon::parse($row->senddate)->format('d/m/Y') : '-';
            $packing  = $row->pk_last ? \Carbon\Carbon::parse($row->pk_last)->format('d/m/Y H:i') : '-';
            if ($row->pk_last && ($row->pk_count ?? 0) > 1) {
                $packing .= ' ('.((int) $row->pk_count).' รายการ)';
            }
            $status   = $row->inner_status_text.' ('.$row->end_job_label.')';

            $sheet->setCellValue("A{$r}", ++$rownum);
            $sheet->setCellValueExplicit("B{$r}", $row->orderno ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$r}", $row->red_bill_code ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue("D{$r}", $row->company_display ?: '-');
            $sheet->setCellValue("E{$r}", $inplan);
            $sheet->getStyle("E{$r}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('CFE2FF');
            $sheet->getStyle("E{$r}")->getFont()->getColor()->setRGB('084298');
            $sheet->setCellValue("F{$r}", $senddate);
            $sheet->setCellValue("G{$r}", $custwant);
            $sheet->getStyle("G{$r}")->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setRGB('F8D7DA');
            $sheet->getStyle("G{$r}")->getFont()->getColor()->setRGB('842029');
            $sheet->setCellValue("H{$r}", $packing);
            // น้ำหนักบรรจุรวม (pk_weight) — 16/12/2569
            $sheet->setCellValue("I{$r}", $row->pk_weight !== null ? number_format((float) $row->pk_weight, 2) : '-');
            // เกรดเข้าคลัง — 18/12/2569
            $sheet->setCellValueExplicit("J{$r}", ($row->wh_grade_text ?? '') !== '' ? $row->wh_grade_text : '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("K{$r}", $row->itemno ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            // Lot (tb_planning.lot) — 16/12/2569
            $sheet->setCellValueExplicit("L{$r}", ($row->lot ?? '') !== '' ? $row->lot : '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            // น้ำหนัก TP (tb_planning.weight) แทน quantity — 09/11/2569
            $sheet->setCellValue("M{$r}", $row->weight !== null ? number_format($row->weight, 2) : '-');
            $sheet->setCellValueExplicit("N{$r}", $row->machine_no ?: '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            // นน.ผลิตได้รวม (tb_planning.weight_produced) — 15/12/2569 ตามที่ผู้ใช้สั่ง
            $sheet->setCellValue("O{$r}", $row->weight_produced !== null && $row->weight_produced !== '' ? number_format((float) $row->weight_produced, 2) : '-');
            $sheet->setCellValue("P{$r}", $status);
            // ส่งคืนเม็ด Resin / เลขที่ใบส่ง (24/11/2569)
            $sheet->setCellValueExplicit("Q{$r}", ($row->resin_return ?? '') !== '' ? $row->resin_return : '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("R{$r}", ($row->delivery_no ?? '') !== '' ? $row->delivery_no : '-', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $r++;
        }

        if ($rows->isEmpty()) {
            $sheet->setCellValue("A{$r}", 'ไม่พบข้อมูลตามเงื่อนไขที่เลือก');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $fileName = $filePrefix.'-'.now()->format('Ymd-His').'.xls';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xls($spreadsheet))->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.ms-excel',
        ]);
    }

    public function pdf(Request $request)
    {
        return $this->reportPdfResponse($this->buildReportRows(), 'รายงานวางแผนการผลิต', 'planning.pdf');
    }

    /**
     * ออก PDF ผังรายงานวางแผนการผลิต (18 คอลัมน์ — + เกรดเข้าคลัง 18/12/2569) จากแถวที่ประกอบด้วย buildReportRows()
     * ใช้ร่วมกับ OrderPlanController::pdf() (16/12/2569)
     */
    public function reportPdfResponse($rows, string $title, string $fileName, string $subtitle = '')
    {
        // 16/12/2569: 17 คอลัมน์ × หลายร้อยแถว mPDF ใช้หน่วยความจำเกิน 128M (ทดสอบ 363 แถว) — ขยายเฉพาะ request นี้
        ini_set('memory_limit', '512M');

        $html = view('production-planning.planning.partials.report-pdf', [
            'rows'    => $rows,
            'headers' => $this->reportHeaders(),
            'title'   => $title,
            'subtitle' => $subtitle, // 18/12/2569: เงื่อนไขการค้นหา (ใช้เฉพาะ Order Plan)
        ])->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode'          => 'utf-8',
            'format'        => 'A4-L', // แนวนอน (คอลัมน์เยอะ)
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
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    public function edit()
    {
        // role Sale / MK Admin ดูหน้าวางแผนได้อย่างเดียว (07/11/2569)
        if ($deny = $this->denyPlanningWrite()) {
            return $deny;
        }

        $planning_id = request('planning_id');
        $planning_header_id = request('planning_header_id');

        $planning_header = null;

        if ($planning_id) {
            $planning = Planning::find($planning_id);
            if ($planning) {
                $planning_header = PlanningHeader::with('plannings.subHeadersRecursive')
                    ->find($planning->planning_header_id);
            }
        } elseif ($planning_header_id) {
            $planning_header = PlanningHeader::with('plannings.subHeadersRecursive')
                ->find($planning_header_id);
        }

        // เงื่อนไขปิดออเดอร์: end_job ของ item ทั้งต้นไม้ (recursive) ต้องเป็น 'Y' ครบทุกแถว
        $all_jobs_done = $planning_header ? $this->allEndJobsDone($planning_header) : false;

        $html = view('production-planning.planning.planning-form', [
            'planning_header' => $planning_header,
            'all_jobs_done'   => $all_jobs_done,
        ])->render();

        return response()->json([
            'status' => 200,
            'data' => $html
        ]);
    }

    public function editItem()
    {
        // role Sale / MK Admin ดูหน้าวางแผนได้อย่างเดียว (07/11/2569)
        if ($deny = $this->denyPlanningWrite()) {
            return $deny;
        }

        $planning_id        = request('planning_id');
        $planning_header_id = request('planning_header_id');

        $planning_item  = null;
        $semi_list      = [];
        $pigment_list   = [];
        $parent_orderno = null;
        $last_itemno    = null;

        $parent_header = null;

        if ($planning_id) {
            $planning_item = Planning::with('planning_header')->find($planning_id);

            if ($planning_item) {
                $parent_header  = $planning_item->planning_header;
                $parent_orderno = $parent_header?->orderno;

                // โหลดทุกรายการพร้อมสถานะ (รออนุมัติ = แก้ไขได้, อนุมัติ/ปฏิเสธ = ล็อกอ่านอย่างเดียว)
                $mapRow = function (SemiPigment $r) {
                    return [
                        'id'                  => $r->id,
                        'company'             => $r->company,
                        'mdate'               => !empty($r->order_date) ? $r->order_date : null,
                        'custwant'            => !empty($r->want_date) ? $r->want_date : null,
                        'custno'              => $r->custno,
                        'itemno'              => $r->itemno,
                        'semi_code'           => $r->semi_code,
                        'primary_color'       => $r->primary_color,
                        'weight_request'      => $r->weight_request,
                        'balance'             => $r->balance,
                        'lot_no'              => $r->lot_no,
                        'retrospective'       => $r->retrospective,
                        'increase_production' => $r->increase_production,
                        'weight_production'   => $r->weight_production,
                        'red_bill_code'       => $r->red_bill_code,
                        'status'              => $r->status,
                        'status_label'        => $r->statusLabel(),
                        // แผนการผลิตที่สร้างจาก semi นี้ (ถ้าอนุมัติแล้ว) — ใช้แสดงสถานะในคอลัมน์ "จัดการ"
                        'result_planning_id'  => $r->result_planning_id,
                        'plan_status'         => $r->result_planning?->planning_status,
                        // สถานะปิดงานของแผนที่สร้างจาก semi นี้ (คอลัมน์ end_job ของ tb_planning)
                        'plan_end_job'        => $r->result_planning?->end_job,
                        // สถานะปิดออเดอร์ของแผน semi (end_order ของ tb_planning_header) — ใช้เป็นเกณฑ์ปิด end_job ใบแม่
                        'plan_end_order'      => $r->result_planning?->planning_header?->end_order,
                        'plan_code'           => $r->result_planning?->planning_header?->planning_code,
                    ];
                };

                // เรียงให้ "รออนุมัติ" อยู่บนสุด แล้วตามด้วยอนุมัติ/ปฏิเสธ
                $orderByStatus = "FIELD(status, 'request', 'approved', 'reject')";

                $semi_list = SemiPigment::with('result_planning.planning_header')
                    ->where('planning_id', $planning_id)
                    ->where('type', 'semi')
                    ->orderByRaw($orderByStatus)
                    ->orderBy('id')
                    ->get()->map($mapRow)->values()->toArray();

                // Pigment แยกเป็นตารางของตัวเอง (tb_pigment) — ไม่มีฟิลด์ semi (company/semi_code/primary_color/lot_no/red_bill/increase)
                $mapPigmentRow = function (Pigment $r) {
                    return [
                        'id'                => $r->id,
                        'mdate'             => !empty($r->order_date) ? $r->order_date : null,
                        'custwant'          => !empty($r->want_date) ? $r->want_date : null,
                        'custno'            => $r->custno,
                        'itemno'            => $r->itemno,
                        'weight_request'    => $r->weight_request,
                        'balance'           => $r->balance,
                        'retrospective'     => $r->retrospective,
                        'weight_production' => $r->weight_production,
                        'status'            => $r->status,
                        'status_label'      => $r->statusLabel(),
                    ];
                };

                $pigment_list = Pigment::where('planning_id', $planning_id)
                    ->orderByRaw($orderByStatus)
                    ->orderBy('id')
                    ->get()->map($mapPigmentRow)->values()->toArray();
            }
        } elseif ($planning_header_id) {
            $parent_header  = PlanningHeader::find($planning_header_id);
            $parent_orderno = $parent_header?->orderno;

            // ตั้งต้น Item No. ให้ item ใหม่ ด้วย itemno ของ item ล่าสุดใน header เดียวกัน
            $last_itemno = Planning::where('planning_header_id', $planning_header_id)
                ->whereNotNull('itemno')
                ->where('itemno', '!=', '')
                ->orderByDesc('id')
                ->value('itemno');
        }

        // เพิ่ม item ใหม่: ตั้งต้น Lot / น้ำหนัก TP / วันที่ / หมายเหตุ MK จากใบสั่งซื้อของ header (22/10/2569)
        $order_defaults = (!$planning_item && $parent_header)
            ? $this->orderItemDefaults($parent_header, $last_itemno)
            : null;

        // แผนกจริงของ item: ใช้แผนกที่ตั้งไว้ที่ item ก่อน ถ้าว่างจึง fallback ไปที่ header
        $item_company = ($planning_item && $planning_item->company)
            ? $planning_item->company
            : $parent_header?->company;

        $machines = Machine::where('dept', $item_company)->get();

        // สถานะ Planning ตามแผนก (company) ของ item — เฉพาะที่เปิดใช้งาน
        // dept ใน tb_planning_status เก็บเป็น id ของ tb_departments จึง map ชื่อแผนก (company) → id ก่อน
        $dept_id = \App\Models\Department::where('name', $item_company)->value('id');
        $planning_statuses = PlanningStatus::where('dept', $dept_id)
            ->where('is_active', 'Y')
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // รายชื่อแผนก (department) สำหรับ dropdown Company ใน modal เพิ่ม Semi/Pigment
        $departments = Department::where('is_active', 'Y')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);

        // เงื่อนไขปิดงาน (end_job): งาน Semi ของ item นี้ต้องจบงานครบก่อนจึงจะติ๊กได้ (item ใหม่ยังไม่มี semi → true)
        $item_semi_jobs_done = $planning_item ? $this->itemSemiJobsDone($planning_item) : true;

        // พนักงานผู้รับผิดชอบ: รายชื่อพนักงานในแผนก (emp.dept = company ของ item)
        $employees    = $this->employeesByDept($item_company);
        $selected_emp = $planning_item?->empno ? Emp::find($planning_item->empno) : null;

        // สถานะวิธีการผลิต: master (dropdown) + แถวเดิมของ item
        $prod_methods     = ProdMethod::where('is_active', 'Y')
            ->orderBy('sort', 'asc')->orderBy('name', 'asc')
            ->get(['id', 'name']);
        $prod_method_rows = $planning_item ? $planning_item->prodMethods : collect();

        // กะการผลิต (master tb_work_shift, 10/11/2569) — เก็บลง tb_planning.work_shift เป็น "ชื่อกะ" (ข้อความ)
        $work_shifts = \App\Models\WorkShift::activeNames();

        // หมายเหตุวางแผน (master) — ตัวเลือก dropdown เฉพาะที่เปิดใช้งาน (เก็บลง tb_planning.planning_remark เป็นข้อความ)
        $planning_remarks = \App\Models\PlanningRemark::where('is_active', 'Y')
            ->orderBy('sort', 'asc')->orderBy('id', 'asc')
            ->pluck('name');

        // สถานะ QC (master) — ตัวเลือก dropdown เฉพาะที่เปิดใช้งาน (เก็บลง tb_planning.qc_status เป็น "id" อ้างอิง tb_qc_status)
        $qc_statuses = \App\Models\QcStatus::where('is_active', 'Y')
            ->orderBy('sort', 'asc')->orderBy('id', 'asc')
            ->get(['id', 'name']);
        // ถ้าค่าที่บันทึกไว้เป็น id ของสถานะที่ถูกปิดใช้งาน/ลบไปแล้ว → เติมกลับเข้า list ให้ยังแสดง (กันค่าหาย)
        $current_qc_id = $planning_item?->qc_status;
        if ($current_qc_id && !$qc_statuses->contains('id', $current_qc_id)) {
            $extra = \App\Models\QcStatus::find($current_qc_id);
            if ($extra) {
                $qc_statuses->push($extra);
            }
        }

        $html = view('production-planning.planning.planning-item-form', [
            'planning_item'      => $planning_item,
            'planning_header_id' => $planning_header_id,
            'parent_header'      => $parent_header,
            'semi_list'          => $semi_list,
            'pigment_list'       => $pigment_list,
            'parent_orderno'     => $parent_orderno,
            'last_itemno'        => $last_itemno,
            'order_defaults'     => $order_defaults,
            'machines' => $machines,
            'planning_statuses' => $planning_statuses,
            'departments' => $departments,
            'item_semi_jobs_done' => $item_semi_jobs_done,
            'employees'    => $employees,
            'selected_emp' => $selected_emp,
            'prod_methods'     => $prod_methods,
            'prod_method_rows' => $prod_method_rows,
            // การบรรจุ (tb_planning_packing) — แถวเดิมของ item (item ใหม่ = ว่าง)
            'packing_rows'     => $planning_item ? $planning_item->packings : collect(),
            // การเข้าคลัง (tb_planning_warehouse, 29/10/2569) — แถวเดิมของ item (item ใหม่ = ว่าง)
            'warehouse_rows'   => $planning_item ? $planning_item->warehouses : collect(),
            'planning_remarks' => $planning_remarks,
            'work_shifts'      => $work_shifts,
            'qc_statuses'      => $qc_statuses,
            // วันหยุด (tb_holiday ที่เปิดใช้งาน) + วันหยุดประจำสัปดาห์ — ให้ JS เตือนตอนเลือกวันหยุด
            'holidays'         => HolidayService::activeMap(),
            'weekly_off'       => HolidayService::weeklyOff(),
        ])->render();

        return response()->json([
            'status' => 200,
            'data'   => $html
        ]);
    }

    // รายชื่อพนักงานผู้รับผิดชอบตามแผนก (emp.dept = ชื่อแผนก) เฉพาะที่เปิดใช้งาน
    private function employeesByDept(?string $dept)
    {
        if (!$dept) {
            return collect();
        }

        return Emp::where('dept', $dept)
            ->where('is_active', 'Y')
            ->orderBy('empname', 'asc')
            ->get(['empno', 'empname', 'empsur']);
    }

    // คืนตัวเลือกเครื่องจักร + สถานะ Planning + พนักงาน ตามแผนก (company) ที่เลือก
    // ใช้เมื่อผู้ใช้เปลี่ยน dropdown แผนกในโมดัลแก้ไข item เพื่อโหลดชุดตัวเลือกใหม่
    // ค่าตั้งต้นจากใบสั่งซื้อ สำหรับฟอร์มเพิ่ม Planning Item — เรียกตอนผู้ใช้เปลี่ยน Item No. (22/10/2569)
    public function orderDefaults(Request $request)
    {
        $header = PlanningHeader::find($request->get('planning_header_id'));

        return response()->json([
            'status' => 200,
            'data'   => $header ? $this->orderItemDefaults($header, $request->get('itemno')) : null,
        ]);
    }

    // หารายการใน suborder ของใบสั่งซื้อ (morder.Orderno = header.orderno) ที่ Itemno ตรงกับ $itemno
    // → คืนค่าตั้งต้นของฟอร์ม Planning Item / ไม่พบ = null
    // น้ำหนัก TP = suborder.Production (P) · วันที่สั่ง = morder.Mdate · มีหลายแถว Itemno ซ้ำ = แถวแรก (Runno น้อยสุด)
    private function orderItemDefaults(PlanningHeader $header, ?string $itemno): ?array
    {
        $orderno = trim((string) $header->orderno);
        $itemno  = trim((string) $itemno);
        if ($orderno === '' || $itemno === '') {
            return null;
        }

        $row = DB::table('suborder')
            ->join('morder', 'morder.Orderno', '=', 'suborder.Orderno')
            ->where('suborder.Orderno', $orderno)
            ->where('suborder.Itemno', $itemno)
            ->orderBy('suborder.Runno')
            ->first([
                'suborder.Lotno', 'suborder.Production', 'suborder.custwant',
                'suborder.senddate', 'suborder.Remark', 'morder.Mdate',
            ]);

        if (!$row) {
            return null;
        }

        $ymd = fn ($v) => $v ? substr((string) $v, 0, 10) : '';

        return [
            'lot'      => trim((string) $row->Lotno),
            'weight'   => (float) ($row->Production ?? 0),
            'mdate'    => $ymd($row->Mdate),
            'custwant' => $ymd($row->custwant),
            'senddate' => $ymd($row->senddate),
            'remark'   => trim((string) $row->Remark),
        ];
    }

    public function deptOptions(Request $request)
    {
        $company = $request->get('company');

        // code = ค่าที่บันทึกลง machine_no, label = รหัส + ความเร็วรอบสำหรับแสดงใน dropdown
        $machines = Machine::where('dept', $company)
            ->get()
            ->map(fn (Machine $m) => [
                'code'  => $m->MBX,
                'label' => $m->displayLabel(),
            ])
            ->values();

        // dept ใน tb_planning_status เก็บเป็น id ของ tb_departments จึง map ชื่อแผนก → id ก่อน
        $dept_id = Department::where('name', $company)->value('id');
        $statuses = PlanningStatus::where('dept', $dept_id)
            ->where('is_active', 'Y')
            ->orderBy('sort', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            // คืน is_warehouse ด้วย ให้ฟอร์มเปิด/ปิดการ์ดการเข้าคลังตามสถานะ (29/10/2569)
            ->map(fn ($s) => [
                'name'         => $s->name,
                'is_warehouse' => $s->is_warehouse === 'Y' ? 'Y' : 'N',
            ])
            ->values();

        $employees =$this->employeesByDept($company)->map(fn ($e) => [
            'empno' => $e->empno,
            'name'  => trim($e->empname.' '.$e->empsur),
        ])->values();

        return response()->json([
            'status'    => 200,
            'machines'  => $machines,
            'statuses'  => $statuses,
            'employees' => $employees,
        ]);
    }

    public function saveItem(Request $request)
    {
        // role Sale / MK Admin ดูหน้าวางแผนได้อย่างเดียว (07/11/2569)
        if ($deny = $this->denyPlanningWrite()) {
            return $deny;
        }

        // ช่องตัวเลขในฟอร์มแสดงผลด้วย number_format จึงอาจมีจุลภาคหลักพัน (เช่น "1,250.00")
        // ตัดจุลภาคออกก่อน validate ไม่งั้น rule numeric จะไม่ผ่าน
        // หมายเหตุ: weight_packing ย้ายไปเป็น array (ตารางลูก tb_planning_packing) — ตัดคอมมาใน syncPackings แทน
        foreach (['quantity', 'weight', 'weight_produced'] as $numeric_field) {
            if ($request->filled($numeric_field)) {
                $request->merge([
                    $numeric_field => str_replace(',', '', $request->input($numeric_field)),
                ]);
            }
        }

        $validator = Validator::make($request->all(), [
            'planning_header_id' => 'required|exists:tb_planning_header,id',
            'company'            => 'nullable|string|max:255',
            'itemno'             => 'required|string|max:255',
            'quantity'           => 'nullable|numeric|min:0',
            'lot'                => 'nullable|string|max:255',
            'weight'             => 'nullable|numeric|min:0',
            'weight_produced'    => 'nullable|numeric|min:0',
            'red_bill_code'      => 'nullable|string|max:255',
            'cycles'             => 'nullable|string|max:25',
            // ส่งคืนเม็ด Resin / เลขที่ใบส่ง (24/11/2569)
            'resin_return'       => 'nullable|string|max:255',
            'delivery_no'        => 'nullable|string|max:50',
            'end_job'          => 'nullable|in:Y,N',
            'empno'              => 'nullable|string|max:50|exists:emp,empno',
            'machine_no'         => 'nullable|string|max:255',
            'plan_type'          => 'nullable|string|max:255',
            'planning_status'    => 'nullable|string|max:255',
            'inplan'         => 'nullable|date',
            'work_shift'         => 'nullable|string|max:50',
            'start_date'         => 'nullable|date',
            'start_time'         => 'nullable|date_format:H:i',
            'end_date'           => 'nullable|date',
            'end_time'           => 'nullable|date_format:H:i',
            'qc_date'            => 'nullable|date',
            'qc_time'            => 'nullable|string|max:10',
            'qc_status'          => 'nullable|integer|exists:tb_qc_status,id',
            // การบรรจุ (ตารางลูก tb_planning_packing) — array คู่ขนาน
            'packing_id'         => 'nullable|array',
            'packing_id.*'       => 'nullable|integer',
            'packing_datetime'   => 'nullable|array',
            'packing_datetime.*' => 'nullable|string|max:255',
            'weight_packing'     => 'nullable|array',
            'weight_packing.*'   => 'nullable|string|max:255',
            'pack_remark'        => 'nullable|array',
            'pack_remark.*'      => 'nullable|string|max:1000',
            // ชุดการบรรจุ: เกรด / นน.เข้าคลัง / นน.ต่อหน่วย (16/12/2569)
            'pack_grade'              => 'nullable|array',
            'pack_grade.*'            => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Models\PlanningPacking::grades())],
            'pack_weight_warehouse'   => 'nullable|array',
            'pack_weight_warehouse.*' => 'nullable|string|max:255',
            'pack_weight_unit'        => 'nullable|array',
            'pack_weight_unit.*'      => 'nullable|string|max:255',
            // การเข้าคลัง (ตารางลูก tb_planning_warehouse, 29/10/2569) — array คู่ขนาน
            'warehouse_id'         => 'nullable|array',
            'warehouse_id.*'       => 'nullable|integer',
            'warehouse_datetime'   => 'nullable|array',
            'warehouse_datetime.*' => 'nullable|string|max:255',
            'weight_warehouse'     => 'nullable|array',
            'weight_warehouse.*'   => 'nullable|string|max:255',
            'warehouse_remark'     => 'nullable|array',
            'warehouse_remark.*'   => 'nullable|string|max:1000',
            // เกรดการเข้าคลัง (tb_planning_warehouse.warehouse_grade, 18/12/2569) — ตัวเลือกชุดเดียวกับเกรดการบรรจุ
            //   ไม่บังคับ Rule::in เพราะฟอร์มส่งค่าเดิมนอกรายการกลับมาได้ ("(ค่าเดิม)")
            'warehouse_grade'      => 'nullable|array',
            'warehouse_grade.*'    => 'nullable|string|max:20',
            'shortage_remark'    => 'nullable|string|max:1000',
            'planning_remark'    => 'nullable|string|max:1000',
            'mdate'              => 'nullable|date',
            'custwant'           => 'nullable|date',
            'senddate'           => 'nullable|date',
            'senddate_remark'    => 'nullable|string|max:255', // หมายเหตุการเปลี่ยน senddate (16/12/2569)
            // สถานะวิธีการผลิต (การ์ดสีน้ำเงิน) — array คู่ขนาน
            'prod_method_id'     => 'nullable|array',
            'prod_method_id.*'   => 'nullable|integer|exists:tb_prod_method,id',
            'prod_method_date.*' => 'nullable|date',
            'prod_method_start.*'=> 'nullable|date_format:H:i',
            'prod_method_end.*'  => 'nullable|date_format:H:i',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors()
            ]);
        }

        // ออเดอร์ถูกปิดแล้ว (end_order = Y) → ห้ามเพิ่ม/แก้ไข Planning Item ของ header นี้
        // ตรวจซ้ำฝั่ง server กันการ bypass attribute disabled ฝั่ง client (ทั้งเพิ่มใหม่และแก้ไข)
        $target_header = PlanningHeader::find($request->planning_header_id);
        if ($target_header && ($target_header->end_order ?? 'N') === 'Y') {
            return response()->json([
                'status'  => 422,
                'message' => 'ออเดอร์นี้ถูกปิดแล้ว (End Order) ไม่สามารถเพิ่มหรือแก้ไข Planning ได้',
            ]);
        }

        // หมายเหตุ: การบรรจุ (packing_datetime / weight_packing / pack_remark) ไม่อยู่ที่นี่แล้ว
        // ย้ายไปตารางลูก tb_planning_packing (sync ผ่าน syncPackings) — เก็บได้หลายแถวต่อ 1 planning
        $fields = $request->only([
            'planning_header_id', 'company', 'itemno', 'quantity', 'lot', 'weight',
            'weight_produced', 'red_bill_code', 'cycles', 'resin_return', 'delivery_no', 'end_job', 'empno',
            'machine_no', 'plan_type', 'planning_status', 'inplan', 'work_shift', 'start_date', 'start_time', 'end_date', 'end_time',
            'qc_date', 'qc_time', 'qc_status',
            'mdate', 'custwant', 'senddate', 'remark', 'shortage_remark', 'planning_remark'
        ]);

        // qc_status เก็บเป็น id (FK → tb_qc_status) — ค่าว่าง/ไม่เลือก ต้องเป็น NULL ไม่ใช่ '' หรือ 0
        // (คอลัมน์เป็น BIGINT UNSIGNED หลัง migration เปลี่ยนจาก enum)
        $fields['qc_status'] = $request->filled('qc_status') ? (int) $request->qc_status : null;

        // เลขที่ใบเบิกออกใบแดง (red_bill_code) ต้องไม่ซ้ำกันทุก item (unique index บน tb_planning, 14/09/2569)
        //   - normalize ค่าว่าง/เว้นวรรค → NULL (unique index ยอม NULL ซ้ำได้ แต่ '' ซ้ำไม่ได้)
        //   - ถ้ามีค่า → เช็คว่าซ้ำกับแถวอื่นไหม (แก้ไข = ยกเว้นแถวตัวเอง) ซ้ำ → บล็อก 422
        $red_bill = trim((string) ($fields['red_bill_code'] ?? ''));
        $fields['red_bill_code'] = $red_bill === '' ? null : $red_bill;

        if ($fields['red_bill_code'] !== null) {
            $red_bill_dup = Planning::where('red_bill_code', $fields['red_bill_code'])
                ->when(!empty($request->planning_id), fn ($q) => $q->where('id', '!=', $request->planning_id))
                ->exists();

            if ($red_bill_dup) {
                return response()->json([
                    'status'             => 422,
                    'message'            => 'เลขที่ใบเบิกออกใบแดง (Red Bill) "' . $fields['red_bill_code'] . '" ถูกใช้ไปแล้ว กรุณาใช้เลขที่ไม่ซ้ำ',
                    'red_bill_duplicate' => true,
                ]);
            }
        }

        // หมายเหตุ: Semi / Pigment ไม่ถูกบันทึกที่นี่อีกต่อไป
        // ย้ายไปบันทึกลงฐานข้อมูลทันทีผ่าน modal เพิ่ม/แก้ไข Semi (SemiPigmentController::entryStore/entryUpdate)

        $planning_id = $request->planning_id;
        $is_update   = !empty($planning_id);

        // การบรรจุจะถูกล็อกเมื่อ item "จบงานอยู่แล้ว" (สถานะ end_job ใน DB ก่อนบันทึกครั้งนี้ = Y)
        //   → ไม่ sync การบรรจุเลย (กันเพิ่ม/แก้ไข/ลบ แม้ client ส่งมา) ให้ตรงกับฟอร์มที่ล็อกช่องไว้
        //   ยึด "สถานะเดิม" ไม่ใช่ค่าที่ส่งมา: ครั้งที่เพิ่งกดปิดงาน (เดิม N) ยังบันทึกการบรรจุได้ตามปกติ
        $was_ended = $is_update && (optional(Planning::find($planning_id))->end_job === 'Y');

        // เงื่อนไขปิดงาน (end_job = Y): ถ้า item มีคำขอ Semi แผน Semi ทุกใบต้องถูกปิดออเดอร์ (end_order = Y) ก่อน
        // ตรวจซ้ำฝั่ง server กันการ bypass attribute disabled ฝั่ง client
        if (($request->end_job ?? 'N') === 'Y' && $is_update) {
            $item = Planning::find($planning_id);
            if ($item && !$this->itemSemiJobsDone($item)) {
                return response()->json([
                    'status'  => 422,
                    'message' => 'ยังปิดงานไม่ได้ เพราะแผน Semi ยังปิดออเดอร์ (End Order) ไม่ครบทุกใบ',
                ]);
            }
        }

        // ธงบอกว่ามีการปิดออเดอร์ให้อัตโนมัติในรอบนี้หรือไม่ (ใช้ประกอบข้อความตอบกลับ)
        $auto_closed_order = false;
        $weight_short = null; // ผลเช็คน้ำหนัก เมื่อจบงานครบแต่ไม่ปิดออเดอร์เพราะน้ำหนักไม่ถึง (26/10/2569)
        $weight_touched = true; // เพิ่ม item ใหม่ = นับว่าแก้ · แก้ไข item เดิมคำนวณด้านล่าง

        // หมายเหตุการเปลี่ยนวันที่กำหนดทบทวน (16/12/2569 ตามที่ผู้ใช้สั่ง)
        //   แก้ item เดิมที่มี senddate อยู่แล้ว และค่าเปลี่ยนไป → ต้องกรอกหมายเหตุ ไม่งั้น 422 (ตรวจก่อนแตะ DB)
        //   เงื่อนไข "มีค่าเดิม + เปลี่ยน" เดียวกับการเขียน senddate_log ด้านล่าง
        $senddate_remark = trim((string) $request->input('senddate_remark', ''));
        $senddate_change = null; // [old, new] เมื่อมีการเปลี่ยน senddate ในรอบนี้
        if ($is_update) {
            $before   = Planning::find($planning_id);
            $old_send = $before && $before->senddate ? \Carbon\Carbon::parse($before->senddate)->format('Y-m-d') : null;
            $new_send = !empty($fields['senddate']) ? \Carbon\Carbon::parse($fields['senddate'])->format('Y-m-d') : null;
            if ($old_send && $old_send !== $new_send) {
                if ($senddate_remark === '') {
                    return response()->json([
                        'status'                   => 422,
                        'message'                  => 'กรุณากรอกหมายเหตุการเปลี่ยนวันที่กำหนดทบทวน (senddate)',
                        'senddate_remark_required' => true,
                    ]);
                }
                $senddate_change = [$old_send, $new_send];
            }
        }

        DB::beginTransaction();
        try {
            // 1) บันทึก / อัปเดต planning หลัก
            if ($is_update) {
                // ปุ่มบันทึกไม่แตะ planning_status — แก้สถานะผ่านปุ่ม "อัพเดทสถานะ" (updateItemStatus) เท่านั้น
                // กันฟอร์มที่เปิดค้างไว้เขียนสถานะเก่าทับสถานะที่ Worker เพิ่งอัพเดท (02/11/2569)
                // ยกเว้นการย้ายแผนกด้านล่างที่ยังล้างสถานะเป็น null เหมือนเดิม
                unset($fields['planning_status']);

                // ช่องที่ Worker/QC เขียนได้ด้วย: บันทึกเฉพาะช่องที่ผู้ใช้แก้จริงในฟอร์มนี้ (02/11/2569)
                // ไม่ได้แก้ = คงค่าใน DB ไว้ ค่าเก่าในฟอร์มที่เปิดค้างจะไม่ทับสิ่งที่เพิ่งอัพเดท
                $weight_touched = $this->fieldTouched($request, 'weight_produced');
                foreach (['weight_produced', 'qc_date', 'qc_time', 'qc_status'] as $shared_field) {
                    if (!$this->fieldTouched($request, $shared_field)) {
                        unset($fields[$shared_field]);
                    }
                }

                // ถ้าวันที่ส่งสินค้า (senddate) เปลี่ยนไปจากเดิม → เก็บค่าเดิมไว้ใน senddate_log (สะสมต่อท้าย คั่นด้วย comma)
                // และบันทึก "เวลาที่เปลี่ยนล่าสุด" ทับลง senddate_changed_at (ค่าเดียว ใช้สำหรับค้นหา)
                // เก็บเฉพาะตอนที่มีค่าเดิมอยู่แล้ว ($old_send) — ถ้าตอนแรกว่างแล้วเพิ่งใส่ค่าใหม่ จะไม่เก็บ
                $existing = Planning::find($planning_id);
                if ($existing) {
                    $old_send = $existing->senddate ? \Carbon\Carbon::parse($existing->senddate)->format('Y-m-d') : null;
                    $new_send = !empty($fields['senddate']) ? \Carbon\Carbon::parse($fields['senddate'])->format('Y-m-d') : null;
                    if ($old_send && $old_send !== $new_send) {
                        $fields['senddate_log'] = $existing->senddate_log
                            ? $existing->senddate_log . ',' . $old_send
                            : $old_send;

                        $fields['senddate_changed_at'] = now()->format('Y-m-d H:i:s');
                    }

                    // ถ้าย้ายแผนก (company เปลี่ยน) → เครื่องจักร/สถานะเดิมเป็นของแผนกเก่า ล้างทิ้งเพื่อกันค่าที่ไม่ตรงแผนกใหม่
                    // (กันกรณี JS ฝั่งหน้าเว็บไม่ได้ล้างให้)
                    // ⚠ ล้างเฉพาะเมื่อ "เคยมีแผนกเดิมอยู่จริง" แล้วถูกเปลี่ยนไปแผนกอื่นเท่านั้น
                    //   item ที่เพิ่งสร้างจาก Order (convertplanning) มี company = NULL แต่ฟอร์มเติมแผนกจาก header ให้
                    //   ถ้าไม่กันด้วย $old_company !== null การบันทึกครั้งแรกจะถูกเข้าใจผิดว่า "ย้ายแผนก" (NULL → "MB")
                    //   แล้วล้าง machine_no/planning_status ที่ผู้ใช้เพิ่งกรอกทิ้ง (ครั้งที่สองถึงบันทึกได้ เพราะ company ถูกตั้งแล้ว)
                    $old_company = $existing->company ?: null;
                    $new_company = !empty($fields['company']) ? $fields['company'] : null;
                    if ($old_company !== null && $old_company !== $new_company) {
                        $fields['machine_no']      = null;
                        $fields['planning_status'] = null;
                    }
                }

                Planning::where('id', $planning_id)->update($fields);

                // 1.1) ประวัติการเปลี่ยน senddate + หมายเหตุ (tb_planning_senddate_log, 16/12/2569)
                if ($senddate_change) {
                    $this->logSenddateChange($planning_id, $senddate_change[0], $senddate_change[1], $senddate_remark);
                }
            } else {
                $created     = Planning::create($fields);
                $planning_id = $created->id;
            }

            // 2) sync สถานะวิธีการผลิต (การ์ดสีน้ำเงิน) — ลบของเดิมแล้ว insert ใหม่จาก array ที่ส่งมา
            $this->syncProdMethods($planning_id, $request);

            // 2.1) sync การบรรจุ (การ์ดสีเขียว) — ลบของเดิมแล้ว insert ใหม่จาก array ที่ส่งมา (tb_planning_packing)
            //      ข้ามเมื่อ item จบงานอยู่แล้ว (การบรรจุถูกล็อก) → ไม่แตะแถวบรรจุเดิม
            if (!$was_ended) {
                $this->syncPackings($planning_id, $request, $weight_touched);

                // 2.2) sync การเข้าคลัง (การ์ดสีส้ม, 29/10/2569) — กติกาเดียวกับการบรรจุ (ล็อกเมื่อจบงานแล้ว)
                //      + ทำเฉพาะเมื่อสถานะที่บันทึกเป็น "สถานะเข้าคลัง" (is_warehouse='Y' ใน DB ไม่เชื่อฝั่งจอ)
                //      สถานะอื่น = ไม่แตะแถวเข้าคลังเดิม
                //      ต้องมีช่องเข้าคลังส่งมาด้วย (02/11/2569): สถานะใน DB อาจเพิ่งถูก Worker เปลี่ยนเป็นเข้าคลัง
                //      ขณะที่ฟอร์มยังล็อกการ์ดอยู่ (ช่อง disabled ไม่ถูกส่ง) — ถ้าไม่เช็คแถวของ Worker จะถูกลบทิ้ง
                if ($request->has('warehouse_id') && $this->isWarehouseStatus(Planning::find($planning_id))) {
                    PlanningWarehouse::mergeRows(
                        $planning_id,
                        (array) $request->input('warehouse_id', []),
                        $this->loadedIds($request, 'warehouse_loaded_ids'),
                        (array) $request->input('warehouse_datetime', []),
                        (array) $request->input('weight_warehouse', []),
                        (array) $request->input('warehouse_remark', []),
                        $request->has('warehouse_grade') ? (array) $request->input('warehouse_grade', []) : null
                    );
                }
            }

            // 3) ปิดออเดอร์อัตโนมัติ (auto-close end_order):
            //    เมื่อรอบนี้เป็นการ "ปิดงาน" item (end_job='Y') และทำให้ทุก item ในต้นไม้ของ header
            //    จบงานครบ (allEndJobsDone) → ตั้ง end_order='Y' ให้เอง
            //    - ใช้ predicate เดิม allEndJobsDone ซึ่งเป็นด่านเดียวกับการกดปิดออเดอร์เอง จึงคงเงื่อนไขเดิม
            //    - ครอบคลุมทั้งกรณี header มี planning เดียว และกรณีเหลือ item สุดท้ายที่เพิ่งปิด
            //    - ทำเฉพาะขา "ปิด" เท่านั้น (ไม่ auto-ปลด) และไม่แตะ end_close (ที่ต้องมีหมายเหตุ)
            //    - (26/10/2569 ตามที่ผู้ใช้สั่ง) ต้องผ่านเงื่อนไขน้ำหนักด้วย: ผลรวม weight_produced ของทุก item
            //      ใน header ≥ จำนวนสุทธิ (header.netqty) — ไม่ผ่าน = ไม่ปิดออเดอร์ (item ยังบันทึกตามปกติ)
            if (($request->end_job ?? 'N') === 'Y') {
                $header = PlanningHeader::find($fields['planning_header_id']);
                if ($header && ($header->end_order ?? 'N') !== 'Y' && $this->allEndJobsDone($header)) {
                    $weight_check = $this->weightProducedCheck($header);
                    if ($weight_check['enough']) {
                        $header->update(['end_order' => 'Y']);
                        $auto_closed_order = true;
                    } else {
                        $weight_short = $weight_check;
                    }
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status'  => 500,
                'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()
            ]);
        }

        $message = $is_update ? 'แก้ไขข้อมูล Planning สำเร็จ' : 'เพิ่มข้อมูล Planning สำเร็จ';
        if ($auto_closed_order) {
            $message .= ' และปิดออเดอร์ (End Order) อัตโนมัติแล้ว เพราะทุกรายการจบงานครบ';
        } elseif ($weight_short) {
            $message .= ' แต่ยังไม่ปิดออเดอร์ (End Order) อัตโนมัติ เพราะน้ำหนักที่ผลิตได้รวมของทุกรายการ ('
                . number_format($weight_short['produced'], 2) . ') น้อยกว่าจำนวนสุทธิ ('
                . number_format($weight_short['netqty'], 2) . ')';
        }

        return response()->json([
            'status'             => 200,
            'message'            => $message,
            'planning_header_id' => $fields['planning_header_id'],
            'end_order_auto_closed' => $auto_closed_order,
            'end_order_weight_short' => (bool) $weight_short,
        ]);
    }

    /**
     * บันทึกประวัติการเปลี่ยนวันที่กำหนดทบทวน (senddate) พร้อมหมายเหตุ ลง tb_planning_senddate_log (16/12/2569)
     * เรียกภายในทรานแซกชันของ saveItem (ตาราง InnoDB ทั้งคู่ — rollback ได้จริง)
     */
    private function logSenddateChange($planning_id, ?string $old, ?string $new, string $remark): void
    {
        // ผู้ทำ — ระบบมีบัญชี 2 แบบ (emp = พนักงาน, user = admin) · เก็บชื่อ ณ ตอนนั้นไว้ด้วย
        $account = AccessControl::currentAccount();
        $byType = $by = $byName = null;
        if ($account instanceof Emp) {
            $byType = 'emp';
            $by     = $account->empno;
            $byName = trim($account->empname . ' ' . $account->empsur) ?: $account->empno;
        } elseif ($account) {
            $byType = 'user';
            $by     = (string) $account->id;
            $byName = $account->name;
        }

        PlanningSenddateLog::create([
            'planning_id'     => $planning_id,
            'old_senddate'    => $old,
            'new_senddate'    => $new,
            'remark'          => mb_substr($remark, 0, 255),
            'changed_by_type' => $byType,
            'changed_by'      => $by,
            'changed_by_name' => $byName !== null ? mb_substr($byName, 0, 150) : null,
            'changed_at'      => now(),
        ]);
    }

    /**
     * อัพเดทสถานะการวางแผนของ item แยกจากปุ่มบันทึก (ปุ่ม "อัพเดทสถานะ" ในฟอร์ม, 02/11/2569)
     * แตะเฉพาะ planning_status + เขียน tb_planning_status_log (ตารางเดียวกับ Worker portal)
     * current_status = สถานะที่จอแสดงอยู่ ถ้าไม่ตรงกับ DB แปลว่ามีคนเปลี่ยนไปแล้ว → ไม่บันทึก ให้จอแสดงค่าล่าสุดก่อน
     */
    public function updateItemStatus(Request $request)
    {
        // role Sale / MK Admin ดูหน้าวางแผนได้อย่างเดียว (07/11/2569)
        if ($deny = $this->denyPlanningWrite()) {
            return $deny;
        }

        $validator = Validator::make($request->all(), [
            'planning_id'    => 'required|integer|exists:tb_planning,id',
            'status'         => 'nullable|string|max:255',
            'current_status' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
            ]);
        }

        $planning = Planning::find($request->planning_id);
        $header   = PlanningHeader::find($planning->planning_header_id);

        if (($header->end_order ?? 'N') === 'Y') {
            return response()->json([
                'status'  => 422,
                'message' => 'ออเดอร์นี้ถูกปิดแล้ว (End Order) ไม่สามารถอัพเดทสถานะได้',
            ]);
        }

        $old = trim((string) $planning->planning_status);
        $new = trim((string) $request->input('status'));

        if ($old !== trim((string) $request->input('current_status'))) {
            return response()->json([
                'status'         => 422,
                'message'        => 'สถานะของงานนี้ถูกเปลี่ยนเป็น "' . ($old === '' ? 'ไม่ระบุ' : $old) . '" แล้ว กรุณาตรวจสอบก่อนอัพเดทอีกครั้ง',
                'status_changed' => true,
                'current_status' => $old,
            ]);
        }

        if ($old === $new) {
            return response()->json([
                'status'  => 200,
                'message' => 'สถานะไม่มีการเปลี่ยนแปลง',
                'planning_status'    => $old,
                'planning_header_id' => $planning->planning_header_id,
            ]);
        }

        // ต้องเป็นสถานะที่เปิดใช้งานของแผนกงานนี้ (ค่าว่าง = ล้างสถานะ ทำได้เหมือน dropdown เดิม)
        if ($new !== '') {
            $company = $planning->company ?: $header->company;
            $dept_id = Department::where('name', $company)->value('id');
            $valid   = PlanningStatus::where('dept', $dept_id)
                ->where('name', $new)
                ->where('is_active', 'Y')
                ->exists();

            if (!$valid) {
                return response()->json([
                    'status'  => 422,
                    'message' => 'สถานะไม่ถูกต้องสำหรับแผนกของงานนี้',
                ]);
            }
        }

        // changed_by: พนักงาน = empno · admin (ตาราง users) = ชื่อ — id ของ users อาจชนกับ empno ตอน join ชื่อใน log
        $account    = \App\Services\AccessControl::currentAccount();
        $changed_by = $account instanceof Emp
            ? $account->empno
            : mb_substr((string) ($account->name ?? 'admin'), 0, 50);

        DB::transaction(function () use ($planning, $old, $new, $changed_by) {
            Planning::where('id', $planning->id)->update(['planning_status' => $new === '' ? null : $new]);

            DB::table('tb_planning_status_log')->insert([
                'planning_id' => $planning->id,
                'old_status'  => $old === '' ? null : $old,
                'new_status'  => $new === '' ? null : $new,
                'changed_by'  => $changed_by,
                'changed_at'  => now(),
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        });

        return response()->json([
            'status'  => 200,
            'message' => 'อัพเดทสถานะเรียบร้อย',
            'planning_status'    => $new,
            'planning_header_id' => $planning->planning_header_id,
        ]);
    }

    /**
     * sync สถานะวิธีการผลิต (tb_planning_prod_method) ของ planning หนึ่ง ๆ
     * ลบแถวเดิมทั้งหมดแล้ว insert ใหม่จาก array คู่ขนานที่ส่งมา (ข้ามแถวที่ว่างทั้งหมด)
     * เรียกภายในทรานแซกชันของ saveItem
     */
    private function syncProdMethods($planning_id, Request $request): void
    {
        PlanningProdMethod::where('planning_id', $planning_id)->delete();

        $methods = $request->input('prod_method_id', []);
        $dates   = $request->input('prod_method_date', []);
        $starts  = $request->input('prod_method_start', []);
        $ends    = $request->input('prod_method_end', []);

        $count = max(count($methods), count($dates), count($starts), count($ends));

        for ($i = 0; $i < $count; $i++) {
            $method_id = $methods[$i] ?? null;
            $work_date = $dates[$i]   ?? null;
            $start     = $starts[$i]  ?? null;
            $end       = $ends[$i]    ?? null;

            // ข้ามแถวที่ว่างทั้งหมด
            if (empty($method_id) && empty($work_date) && empty($start) && empty($end)) {
                continue;
            }

            PlanningProdMethod::create([
                'planning_id'    => $planning_id,
                'prod_method_id' => $method_id ?: null,
                'work_date'      => $work_date ?: null,
                'start_time'     => $start ?: null,
                'end_time'       => $end ?: null,
                'sort'           => $i,
            ]);
        }
    }

    /**
     * สถานะการวางแผนของ item เป็น "สถานะเข้าคลัง" หรือไม่ (tb_planning_status.is_warehouse = Y, 29/10/2569)
     * จับคู่ด้วยชื่อสถานะ + แผนกของ item (company ว่าง = ใช้แผนกของ header) เหมือนตอนเติม dropdown
     */
    private function isWarehouseStatus(?Planning $planning): bool
    {
        if (!$planning || trim((string) $planning->planning_status) === '') {
            return false;
        }

        $company = $planning->company
            ?: PlanningHeader::where('id', $planning->planning_header_id)->value('company');
        $dept_id = Department::where('name', $company)->value('id');

        return PlanningStatus::where('dept', $dept_id)
            ->where('name', $planning->planning_status)
            ->where('is_warehouse', 'Y')
            ->exists();
    }

    /**
     * บันทึกการบรรจุ (tb_planning_packing) ของ planning หนึ่ง ๆ แบบเทียบ id — ดู PlanningPacking::mergeRows()
     * มีแถวที่ฟอร์มไม่เคยเห็น (Worker เพิ่มระหว่างเปิดฟอร์มค้าง) และผู้ใช้แก้น้ำหนัก → ผลรวมบนจอไม่รวมแถวนั้น
     * จึงคำนวณ weight_produced ใหม่จาก DB
     * เรียกภายในทรานแซกชันของ saveItem
     */
    private function syncPackings($planning_id, Request $request, bool $weight_touched): void
    {
        if (!$request->has('packing_id')) {
            return;
        }

        $loaded_ids = $this->loadedIds($request, 'packing_loaded_ids');
        $has_unseen = PlanningPacking::where('planning_id', $planning_id)
            ->whereNotIn('id', $loaded_ids)
            ->exists();

        PlanningPacking::mergeRows(
            $planning_id,
            (array) $request->input('packing_id', []),
            $loaded_ids,
            (array) $request->input('packing_datetime', []),
            (array) $request->input('weight_packing', []),
            (array) $request->input('pack_remark', []),
            PlanningPacking::extraFromRequest($request)
        );

        if ($has_unseen && $weight_touched) {
            $total = PlanningPacking::totalWeight($planning_id);
            if ($total !== null) {
                Planning::where('id', $planning_id)->update(['weight_produced' => $total]);
            }
        }
    }

    // id ของแถวตารางลูกที่ฟอร์มโหลดมาตอนเปิด (hidden คั่นด้วยคอมมา)
    private function loadedIds(Request $request, string $key): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $request->input($key)))));
    }

    // ผู้ใช้แก้ช่องนี้จากค่าตอนเปิดฟอร์มหรือไม่ — เทียบกับ hidden original_<ช่อง> · ไม่มี hidden = ถือว่าแก้
    private function fieldTouched(Request $request, string $field): bool
    {
        if (!$request->has('original_' . $field)) {
            return true;
        }

        $normalize = fn ($value) => str_replace(',', '', trim((string) $value));
        $value     = $normalize($request->input($field));
        $original  = $normalize($request->input('original_' . $field));

        // ตัวเลขจัดรูปแบบใหม่ได้ (1250 กับ 1,250.00) จึงเทียบค่าตัวเลข ไม่เทียบข้อความ
        if (is_numeric($value) && is_numeric($original)) {
            return (float) $value !== (float) $original;
        }

        return $value !== $original;
    }

    /**
     * รวบรวมค่า end_job ของ item ตรงของ header + item ของ sub-header (semi/pigment) ทุกชั้นแบบ recursive
     * (อ้างอิงรูปแบบเดียวกับ OrderPlanController::collectStatuses)
     */
    private function collectEndJobs($plannings, array &$jobs): void
    {
        foreach ($plannings as $p) {
            $jobs[] = $p->end_job;
            foreach ($p->subHeadersRecursive as $header) {
                $this->collectEndJobs($header->planningsRecursive, $jobs);
            }
        }
    }

    /**
     * เงื่อนไขน้ำหนักก่อนปิดออเดอร์อัตโนมัติ (26/10/2569):
     * ผลรวม weight_produced ของ item ตรงของ header (tb_planning ที่ planning_header_id = header นี้ — "แผนย่อย")
     * ต้อง ≥ จำนวนสุทธิ (tb_planning_header.netqty)
     * - netqty ว่าง / ไม่ใช่ตัวเลข / ≤ 0 = ไม่มีเกณฑ์ ⇒ ผ่าน (คงพฤติกรรมเดิม)
     * - ไม่นับ item ในแผน semi/pigment ลูก (มี netqty ของตัวเอง)
     */
    private function weightProducedCheck(PlanningHeader $header): array
    {
        $netqty   = is_numeric($header->netqty) ? (float) $header->netqty : 0.0;
        $produced = (float) Planning::where('planning_header_id', $header->id)->sum('weight_produced');

        return [
            'enough'   => $netqty <= 0 || round($produced, 6) >= round($netqty, 6),
            'produced' => $produced,
            'netqty'   => $netqty,
        ];
    }

    /**
     * true เมื่อมี item อย่างน้อย 1 รายการ และ end_job ทุกแถวที่เกี่ยวข้อง (recursive) = 'Y'
     */
    private function allEndJobsDone(PlanningHeader $header): bool
    {
        $header->loadMissing('plannings.subHeadersRecursive');
        $jobs = [];
        $this->collectEndJobs($header->plannings, $jobs);

        return count($jobs) > 0 && collect($jobs)->every(fn ($j) => $j === 'Y');
    }

    /**
     * true เมื่องาน Semi ของ item นี้ "จบงาน" ครบทุกรายการ (ใช้เป็นเงื่อนไขก่อนอนุญาตให้ปิดงาน end_job ของ item)
     * - ถ้า item ไม่มีคำขอ Semi เลย → ไม่มีข้อจำกัด (คืน true)
     *
     * เงื่อนไข (ตรงกับสถานะที่แสดงในคอลัมน์ "จัดการ" ของตาราง Semi ใน modal) — คำขอ Semi ที่ไม่ถูกปฏิเสธ
     * (status != reject) ทุกใบต้อง:
     *   1) "สร้างแผนการผลิตแล้ว" (มี result_planning_id) — ถ้ายังรออนุมัติ/อนุมัติแล้วแต่ยังไม่สร้างแผน → ยังปิดงานไม่ได้
     *   2) แผน Semi ที่สร้าง (tb_planning_header ของ result_planning) ต้อง "ปิดออเดอร์" (end_order = 'Y') แล้ว
     *
     * หมายเหตุ: เมื่อสร้างแผนจาก Semi ระบบสร้าง tb_planning_header (plan_type=semi) ให้ 1 ใบ ซึ่งมี end_order
     * ของตัวเอง — และ end_order = 'Y' ตั้งได้ก็ต่อเมื่อ end_job ของ item ในแผน semi นั้นครบแล้ว (allEndJobsDone)
     * จึงใช้ end_order เป็นสัญญาณ "แผน semi เสร็จสมบูรณ์" ที่ตรงความหมายกว่าการไล่เช็ค end_job รายตัว
     */
    private function itemSemiJobsDone(Planning $item): bool
    {
        $semis = SemiPigment::with('result_planning.planning_header')
            ->where('planning_id', $item->id)
            ->where('type', 'semi')
            ->where('status', '!=', SemiPigment::STATUS_REJECT)
            ->get();

        foreach ($semis as $semi) {
            // (1) ยังไม่ได้สร้างแผนการผลิต (รออนุมัติ / อนุมัติแล้วแต่ยังไม่สร้าง) → ยังปิดงานไม่ได้
            //     result_planning_id ว่าง = NULL หรือ 0 (ให้ตรงกับ !empty() ที่ใช้แสดงผลใน modal)
            if (empty($semi->result_planning_id)) {
                return false;
            }

            // (2) สร้างแผนแล้ว แต่แผน Semi นั้นยังไม่ถูกปิดออเดอร์ (end_order != 'Y') → ยังปิดงานไม่ได้
            $semi_header = $semi->result_planning?->planning_header;
            if (($semi_header->end_order ?? 'N') !== 'Y') {
                return false;
            }
        }

        return true;
    }

    /**
     * บันทึกสถานะปิดออเดอร์ (end_order) ของ PlanningHeader
     * - ปลด (N) ได้ตลอด
     * - ติ๊ก (Y) ได้ต่อเมื่อ end_job ของ item ที่เกี่ยวข้องทั้งต้นไม้เป็น 'Y' ครบ (ตรวจซ้ำฝั่ง server กัน bypass)
     */
    public function saveEndOrder(Request $request)
    {
        // role Sale / MK Admin ดูหน้าวางแผนได้อย่างเดียว (07/11/2569)
        if ($deny = $this->denyPlanningWrite()) {
            return $deny;
        }

        $validator = Validator::make($request->all(), [
            'planning_header_id' => 'required|exists:tb_planning_header,id',
            'end_order'          => 'required|in:Y,N',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ]);
        }

        $header = PlanningHeader::find($request->planning_header_id);

        // ตรวจเงื่อนไขเฉพาะตอนจะติ๊กปิดออเดอร์ (Y); การปลด (N) ทำได้เสมอ
        if ($request->end_order === 'Y' && !$this->allEndJobsDone($header)) {
            return response()->json([
                'status'  => 422,
                'message' => 'ยังปิดออเดอร์ไม่ได้ เพราะยังมีรายการที่ยังไม่จบงาน (End Job)',
            ]);
        }

        // (26/10/2569 ตามที่ผู้ใช้สั่ง) ติ๊กปิดออเดอร์เองก็ต้องผ่านเงื่อนไขน้ำหนักเดียวกับการปิดอัตโนมัติ
        if ($request->end_order === 'Y') {
            $weight_check = $this->weightProducedCheck($header);
            if (!$weight_check['enough']) {
                return response()->json([
                    'status'  => 422,
                    'message' => 'ยังปิดออเดอร์ไม่ได้ เพราะน้ำหนักที่ผลิตได้รวมของทุกรายการ ('
                        . number_format($weight_check['produced'], 2) . ') น้อยกว่าจำนวนสุทธิ ('
                        . number_format($weight_check['netqty'], 2) . ')',
                    'weight_short' => true,
                ]);
            }
        }

        $header->update(['end_order' => $request->end_order]);

        return response()->json([
            'status'             => 200,
            'message'            => $request->end_order === 'Y' ? 'ปิดออเดอร์สำเร็จ' : 'ยกเลิกการปิดออเดอร์แล้ว',
            'planning_header_id' => $header->id,
        ]);
    }

    /**
     * บันทึกสถานะปิดจบงาน (end_close) + หมายเหตุ (end_close_remark) ของ PlanningHeader
     * - ปิดจบงานได้เลย ไม่ต้องตรวจ End Job (ตามที่ผู้ใช้กำหนด) ต่างจาก end_order ปกติที่มี gate ของมันเอง
     * - end_close และ end_order เคลื่อนไหวพร้อมกัน (lockstep): ติ๊ก Y → end_order = Y, ปลด N → end_order = N
     * - เมื่อ end_close = Y ต้องมีหมายเหตุ (end_close_remark)
     * - ปิดออเดอร์แล้วโดยไม่ได้ตัดจบ → บันทึกไม่ได้ (22/12/2569)
     */
    public function saveEndClose(Request $request)
    {
        // role Sale / MK Admin ดูหน้าวางแผนได้อย่างเดียว (07/11/2569)
        if ($deny = $this->denyPlanningWrite()) {
            return $deny;
        }

        $validator = Validator::make($request->all(), [
            'planning_header_id' => 'required|exists:tb_planning_header,id',
            'end_close'          => 'required|in:Y,N',
            'end_close_remark'   => 'required_if:end_close,Y|nullable|string|max:1000',
        ], [
            'end_close_remark.required_if' => 'เมื่อปิดจบงาน ต้องระบุหมายเหตุการปิดจบงาน',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ]);
        }

        $header = PlanningHeader::find($request->planning_header_id);

        // (22/12/2569 ตามที่ผู้ใช้สั่ง) ปิดออเดอร์แล้วโดยไม่ได้ตัดจบ → ตัดจบไม่ได้ (รวมการส่ง N ที่จะไปปลด end_order)
        // ใบที่ตัดจบแล้วยังยกเลิกการตัดจบ/แก้หมายเหตุได้
        if ($header->end_order === 'Y' && $header->end_close !== 'Y') {
            return response()->json([
                'status'  => 422,
                'message' => 'ออเดอร์นี้ปิดออเดอร์แล้ว ไม่สามารถตัดจบ Order ได้',
            ]);
        }

        // ปิดจบงาน (end_close) บังคับให้ปิดออเดอร์ (end_order) ตามเสมอ / ปลดก็ปลดพร้อมกัน
        // end_close_date: ติ๊ก Y → บันทึกวันเวลาที่ปิด (คงเวลาปิดเดิมไว้ถ้ามีอยู่แล้ว) / ปลด N → ล้างค่า
        $header->update([
            'end_close'        => $request->end_close,
            'end_close_remark' => $request->end_close_remark,
            'end_order'        => $request->end_close,
            'end_close_date'   => $request->end_close === 'Y'
                ? ($header->end_close_date ?? now())
                : null,
        ]);

        return response()->json([
            'status'             => 200,
            'message'            => $request->end_close === 'Y' ? 'ปิดจบงานสำเร็จ' : 'ยกเลิกการปิดจบงานแล้ว',
            'planning_header_id' => $header->id,
        ]);
    }
}
