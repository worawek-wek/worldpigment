<?php

namespace App\Http\Controllers\Warehouse;

use App\Models\WhItem;
use App\Models\WhUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ตั้งค่าคลังสินค้า → หน่วยนับ (tb_wh_unit) — 21/12/2569 · KG / BAG = หน่วยของระบบ (เปลี่ยนรหัส/ลบไม่ได้) */
class WhUnitController extends WarehouseMasterController
{
    protected function slug(): string
    {
        return 'setting-unit';
    }

    protected function modelClass(): string
    {
        return WhUnit::class;
    }

    protected function columns(): array
    {
        return [
            ['code', 'code', 'รหัสหน่วย', 'text-start', true],
            ['name', 'name', 'ชื่อหน่วย', 'text-start', true],
            ['decimals', 'decimals', 'ทศนิยม', 'text-center', true],
            ['remark', 'remark', 'หมายเหตุ', 'text-start', true],
            ['sort', 'sort', 'ลำดับ', 'text-center', true],
        ];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name', 'remark'];
    }

    protected function decorate($dt): array
    {
        $dt->editColumn('remark', fn ($r) => $r->remark ?: '-');

        return [];
    }

    protected function formView(): string
    {
        return 'warehouse.setting.form-unit';
    }

    protected function deleteError(Model $item): ?string
    {
        return WhItem::where('unit_id', $item->id)->exists()
            ? 'มีสินค้าในทะเบียนใช้หน่วยนี้อยู่ ลบไม่ได้ — ปิดใช้งานแทน'
            : null;
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [[
            'code'     => ['required', 'string', 'max:20', Rule::unique('tb_wh_unit', 'code')->ignore($item?->id)],
            'name'     => 'required|string|max:50',
            'decimals' => 'nullable|integer|min:0|max:6',
            'remark'   => 'nullable|string|max:255',
        ], [
            'code.required'  => 'กรุณากรอกรหัสหน่วย',
            'code.unique'    => 'รหัสหน่วยนี้มีอยู่แล้ว',
            'name.required'  => 'กรุณากรอกชื่อหน่วย',
            'decimals.max'   => 'ทศนิยมได้ไม่เกิน 6 ตำแหน่ง',
        ]];
    }

    protected function payload(Request $request, ?Model $item): array
    {
        return [
            // หน่วยของระบบ: คงรหัสเดิม (โค้ดอ้างด้วยรหัส)
            'code'     => $this->isSystem($item) ? $item->code : strtoupper($request->code),
            'name'     => $request->name,
            'decimals' => (int) $request->decimals,
            'remark'   => $request->remark ?: null,
        ];
    }
}
