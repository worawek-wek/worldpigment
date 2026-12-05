<?php

namespace App\Http\Controllers;

use App\Models\ComplaintCause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

/**
 * ระบบ Complaint & NCR → เมนูย่อย "สรุปสาเหตุ" (06/12/2569 ตามที่ผู้ใช้สั่ง)
 * master tb_complaint_cause (code + ชื่อ) — ใช้เป็นรายการของช่องสรุปสาเหตุใน modal Complaint & NCR
 * โครงเดียวกับ QcStatusController (หน้ารายการ + modal ฟอร์ม + สลับสถานะจากตาราง)
 */
class ComplaintCauseController extends Controller
{
    public function index()
    {
        return view('complaint.cause');
    }

    public function datatable()
    {
        $items = ComplaintCause::select(['id', 'code', 'name', 'sort', 'is_active'])
            ->when(request('search'), function ($q, $search) {
                $q->where(fn ($w) => $w->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            })
            ->when(in_array(request('status'), ['Y', 'N'], true), fn ($q) => $q->where('is_active', request('status')))
            ->when(empty(request('order')), fn ($q) => $q->orderBy('sort')->orderBy('code'));

        return DataTables::of($items)
            ->editColumn('name', fn ($r) => $r->name ?: '-')
            ->addColumn('status_switch', function ($r) {
                $checked = $r->is_active === 'Y' ? 'checked' : '';

                return '<div class="form-check form-switch d-flex justify-content-center mb-0">
                            <input class="form-check-input switch_status" type="checkbox" role="switch" data-id="'.$r->id.'" '.$checked.'>
                        </div>';
            })
            ->addColumn('btnaction', fn ($r) => '<div class="d-flex justify-content-center gap-1">
                    <button type="button" class="btn btn-sm btn-icon btn-warning btn_edit" data-id="'.$r->id.'" title="แก้ไข"><i class="ti ti-pencil ti-sm"></i></button>
                    <button type="button" class="btn btn-sm btn-icon btn-danger btn_delete" data-id="'.$r->id.'" title="ลบ"><i class="ti ti-trash ti-sm"></i></button>
                </div>')
            ->rawColumns(['status_switch', 'btnaction'])
            ->make(true);
    }

    public function edit()
    {
        $item = request('id') ? ComplaintCause::find(request('id')) : null;

        return response()->json([
            'status' => 200,
            'data'   => view('complaint.cause-form', ['item' => $item])->render(),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['code' => trim((string) $request->code), 'name' => trim((string) $request->name)]);

        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string', 'max:20', Rule::unique('tb_complaint_cause', 'code')->ignore($request->id)],
            'name' => 'required|string|max:255',
            'sort' => 'nullable|integer|min:0',
        ], [
            'code.required' => 'กรุณากรอก Code',
            'code.unique'   => 'Code นี้มีอยู่แล้ว',
            'name.required' => 'กรุณากรอกชื่อ',
            'sort.integer'  => 'ลำดับต้องเป็นตัวเลข',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()]);
        }

        ComplaintCause::updateOrCreate(['id' => $request->id], [
            'code'      => $request->code,
            'name'      => $request->name,
            'sort'      => (int) $request->sort,
            'is_active' => $request->has('is_active') ? 'Y' : 'N',
        ]);

        return response()->json(['status' => 200, 'message' => $request->id ? 'แก้ไขข้อมูลสำเร็จ' : 'เพิ่มข้อมูลสำเร็จ']);
    }

    // ลบได้ — nc.CauseType เก็บเป็นข้อความ เรื่องเดิมที่ใช้ code นี้ไม่เปลี่ยน
    public function destroy(Request $request)
    {
        $item = ComplaintCause::find($request->id);
        if (!$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการลบ']);
        }
        $item->delete();

        return response()->json(['status' => 200, 'message' => 'ลบข้อมูลสำเร็จ']);
    }

    public function toggleStatus(Request $request)
    {
        $item = ComplaintCause::find($request->id);
        if (!$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการ']);
        }
        $item->is_active = $request->is_active === 'Y' ? 'Y' : 'N';
        $item->save();

        return response()->json([
            'status'  => 200,
            'message' => $item->is_active === 'Y' ? 'เปิดใช้งานแล้ว' : 'ปิดใช้งานแล้ว',
        ]);
    }
}
