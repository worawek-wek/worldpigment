<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;
use App\Models\Machine;
use App\Models\Department;

class MachineController extends Controller
{
    // รหัสแผนก (dept) ที่มีอยู่จริงในตาราง machine — ใช้เป็นตัวเลือก filter หน้า index
    private function deptCodes()
    {
        return Machine::whereNotNull('dept')
            ->where('dept', '!=', '')
            ->distinct()
            ->orderBy('dept', 'asc')
            ->pluck('dept');
    }

    // กลุ่ม/ประเภท (group) ที่มีอยู่จริงในตาราง machine — ใช้เป็นตัวเลือก filter หน้า index
    private function groupCodes()
    {
        return Machine::whereNotNull('group')
            ->where('group', '!=', '')
            ->distinct()
            ->orderBy('group', 'asc')
            ->pluck('group');
    }

    // รายชื่อแผนกที่เปิดใช้งาน (ใช้เติม dropdown แผนกในฟอร์มเพิ่ม/แก้ไข)
    private function activeDepartments()
    {
        return Department::where('is_active', 'Y')
            ->orderBy('name', 'asc')
            ->get(['id', 'name']);
    }

    public function index()
    {
        return view('machine.index', [
            'dept_codes'  => $this->deptCodes(),
            'group_codes' => $this->groupCodes(),
        ]);
    }

    public function datatable()
    {
        $query = Machine::select(['id', 'dept', 'MBX', 'speed_rpm', 'group', 'sort'])
            ->when(request('search'), function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('MBX', 'like', "%{$search}%")
                        ->orWhere('dept', 'like', "%{$search}%")
                        ->orWhere('group', 'like', "%{$search}%");
                });
            })
            ->when(request('dept'), function ($q, $dept) {
                $q->where('dept', $dept);
            })
            ->when(request('group'), function ($q, $group) {
                $q->where('group', $group);
            })
            // ลำดับเริ่มต้น = ลำดับที่ลากจัดไว้ (sort → id) — ใส่เฉพาะตอนผู้ใช้ไม่ได้คลิกเรียงคอลัมน์อื่น
            // ไม่งั้น Yajra จะเติม order ต่อท้าย ทำให้คลิกหัวคอลัมน์ไม่มีผล (14/12/2569)
            ->when(empty(request('order')), function ($q) {
                $q->orderBy('sort')->orderBy('id');
            });
        // หมายเหตุ: ไม่ hard-code orderBy ที่นี่แล้ว — ให้ Yajra จัดการเรียงตามที่คลิกหัวคอลัมน์
        // (ลำดับเริ่มต้น dept→MBX ถูกกำหนดเป็นค่า default order ในฝั่ง DataTables ของ machine/index)

        $rownum = 0;

        return DataTables::of($query)
            ->addColumn('rownum', function () use (&$rownum) {
                return ++$rownum;
            })
            // ตัดข้อความที่ยาวในตาราง (แสดงย่อ + tooltip ค่าเต็ม)
            ->editColumn('speed_rpm', function ($machine) {
                $full = $machine->speed_rpm;
                if ($full === null || $full === '') {
                    return '<span class="text-muted">-</span>';
                }
                $short = Str::limit($full, 40);
                return '<span title="'.e($full).'">'.e($short).'</span>';
            })
            ->editColumn('group', function ($machine) {
                $val = $machine->group;
                if ($val === null || $val === '') {
                    return '<span class="text-muted">-</span>';
                }
                return e($val);
            })
            // ที่จับสำหรับลากจัดลำดับ (14/12/2569)
            ->addColumn('drag', function ($machine) {
                // แสดงเลข sort ต่อท้ายที่จับ (14/12/2569 ตามที่ผู้ใช้สั่ง)
                return '<span class="mc-handle" data-id="'.$machine->id.'" title="ลากเพื่อจัดลำดับ">'
                    .'<i class="ti ti-grip-vertical"></i></span>'
                    .'<span class="mc-sort-no">'.(int) $machine->sort.'</span>';
            })
            ->addColumn('btnedit', function ($machine) {
                return '<button type="button" class="btn btn-sm btn-icon btn-warning btn_edit me-1" data-id="'.$machine->id.'" title="แก้ไข">
                            <i class="ti ti-pencil ti-sm"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-icon btn-danger btn_delete" data-id="'.$machine->id.'" title="ลบ">
                            <i class="ti ti-trash ti-sm"></i>
                        </button>';
            })
            ->rawColumns(['drag', 'speed_rpm', 'group', 'btnedit'])
            ->make(true);
    }

    public function edit()
    {
        $id = request('id');

        $machine = $id ? Machine::find($id) : null;

        $html = view('machine.machine-form', [
            'machine'     => $machine,
            'departments' => $this->activeDepartments(),
            'total'       => Machine::count(),
        ])->render();

        return response()->json([
            'status' => 200,
            'data'   => $html,
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'dept'      => ['required', 'string', 'max:50', 'exists:tb_departments,name'],
            'MBX'       => ['required', 'string', 'max:20'],
            'speed_rpm' => ['nullable', 'string', 'max:255'],
            'group'     => ['nullable', 'string', 'max:50'],
            'sort'      => ['nullable', 'integer', 'min:1'],
        ], [
            'sort.integer'  => 'ลำดับต้องเป็นตัวเลขจำนวนเต็ม',
            'sort.min'      => 'ลำดับต้องเริ่มที่ 1',
            'dept.required' => 'กรุณาเลือกแผนก',
            'dept.exists'   => 'ไม่พบแผนกที่เลือก',
            'MBX.required'  => 'กรุณากรอกชื่อ/รหัสเครื่องจักร',
            'MBX.max'       => 'ชื่อ/รหัสเครื่องจักรต้องไม่เกิน 20 ตัวอักษร',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ]);
        }

        // กันเครื่องจักรซ้ำ (แผนก + MBX เดียวกัน) — ยกเว้นแถวที่กำลังแก้ไขเอง
        $duplicate = Machine::where('dept', $request->dept)
            ->where('MBX', $request->MBX)
            ->when($request->id, function ($q, $id) {
                $q->where('id', '!=', $id);
            })
            ->exists();

        if ($duplicate) {
            return response()->json([
                'status'  => 422,
                'message' => 'มีเครื่องจักรนี้ในแผนกนี้อยู่แล้ว',
            ]);
        }

        $data = [
            'dept'      => $request->dept,
            'MBX'       => $request->MBX,
            'speed_rpm' => $request->speed_rpm,
            'group'     => $request->group,
        ];

        // เครื่องใหม่ต่อท้ายลำดับสุดท้าย · แก้ไขไม่แตะลำดับเดิม (14/12/2569)
        if (!$request->id) {
            $data['sort'] = (int) Machine::max('sort') + 1;
        }

        $machine = Machine::updateOrCreate(['id' => $request->id], $data);

        // กรอกลำดับในฟอร์ม → ย้ายเครื่องนี้ไปตำแหน่งนั้น (เฉพาะเมื่อต่างจากเดิม) — 14/12/2569
        $pos = $request->filled('sort') ? (int) $request->sort : null;
        if ($pos !== null && $pos !== (int) $machine->sort) {
            $this->moveTo($machine->id, $pos);
        }

        return response()->json([
            'status'  => 200,
            'message' => $request->id ? 'แก้ไขเครื่องจักรสำเร็จ' : 'เพิ่มเครื่องจักรสำเร็จ',
        ]);
    }

    /**
     * บันทึกลำดับหลังลากจัดในตาราง (14/12/2569 ตามที่ผู้ใช้สั่ง)
     *
     * รับ ids = id ของแถวในหน้าที่แสดงอยู่ ตามลำดับใหม่บนจอ แล้วเอา "ค่า sort เดิมของแถวชุดนี้"
     * (เรียงน้อย → มาก) มาแจกใหม่ตามลำดับบนจอ ⇒ ตำแหน่งเทียบกับแถวที่อยู่หน้าอื่น / ถูกกรองออก ไม่เปลี่ยน
     */
    public function reorder(Request $request)
    {
        $ids = collect($request->input('ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return response()->json(['status' => 422, 'message' => 'ไม่มีรายการที่จะจัดลำดับ'], 422);
        }

        $rows = Machine::whereIn('id', $ids)->get(['id', 'sort']);
        if ($rows->count() !== $ids->count()) {
            return response()->json(['status' => 422, 'message' => 'ไม่พบเครื่องจักรบางรายการ กรุณาโหลดหน้าใหม่'], 422);
        }

        // ค่า sort ซ้ำกัน (เช่น ข้อมูลที่เพิ่มนอกระบบ) → ไล่เลขใหม่ทั้งตารางก่อน แล้วอ่านค่าอีกรอบ
        if ($rows->pluck('sort')->unique()->count() !== $rows->count()) {
            $this->renumberAll();
            $rows = Machine::whereIn('id', $ids)->get(['id', 'sort']);
        }

        $slots = $rows->pluck('sort')->sort()->values();
        foreach ($ids as $i => $id) {
            Machine::where('id', $id)->update(['sort' => $slots[$i]]);
        }

        return response()->json(['status' => 200, 'message' => 'บันทึกลำดับแล้ว']);
    }

    // ไล่เลข sort ใหม่ 1..N ตามลำดับปัจจุบัน (sort → id)
    private function renumberAll(): void
    {
        $this->writeOrder(Machine::orderBy('sort')->orderBy('id')->pluck('id')->all());
    }

    // ย้ายเครื่อง $id ไปตำแหน่ง $pos (1 = บนสุด, เกินจำนวน = ท้ายสุด) แล้วไล่เลขทั้งตารางใหม่
    private function moveTo(int $id, int $pos): void
    {
        $others = Machine::where('id', '!=', $id)->orderBy('sort')->orderBy('id')->pluck('id')->all();
        $pos = max(1, min($pos, count($others) + 1));
        array_splice($others, $pos - 1, 0, [$id]);
        $this->writeOrder($others);
    }

    // เขียน sort = 1..N ตามลำดับ id ที่ส่งมา (เขียนเฉพาะแถวที่ค่าเปลี่ยน)
    private function writeOrder(array $ids): void
    {
        $current = Machine::pluck('sort', 'id');
        foreach (array_values($ids) as $i => $id) {
            if ((int) ($current[$id] ?? 0) !== $i + 1) {
                Machine::where('id', $id)->update(['sort' => $i + 1]);
            }
        }
    }

    public function destroy(Request $request)
    {
        $machine = Machine::find($request->id);

        if (!$machine) {
            return response()->json([
                'status'  => 404,
                'message' => 'ไม่พบเครื่องจักรที่ต้องการลบ',
            ]);
        }

        $machine->delete();

        // ไล่เลขใหม่ไม่ให้ลำดับเว้นช่อง (ลำดับในฟอร์ม = ตำแหน่งจริงเสมอ) — 14/12/2569
        $this->renumberAll();

        return response()->json([
            'status'  => 200,
            'message' => 'ลบเครื่องจักรแล้ว',
        ]);
    }
}
