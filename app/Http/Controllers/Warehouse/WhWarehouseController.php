<?php

namespace App\Http\Controllers\Warehouse;

use App\Models\WhLocation;
use App\Models\WhItem;
use App\Models\WhWarehouse;
use App\Services\WhAdjust;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** ตั้งค่าคลังสินค้า → คลังสินค้า (tb_wh_warehouse) — 21/12/2569 */
class WhWarehouseController extends WarehouseMasterController
{
    protected function slug(): string
    {
        return 'setting-warehouse';
    }

    protected function modelClass(): string
    {
        return WhWarehouse::class;
    }

    protected function columns(): array
    {
        return [
            ['code', 'code', 'รหัสคลัง', 'text-start', true],
            ['name', 'name', 'ชื่อคลัง', 'text-start', true],
            ['type_label', 'wh_type', 'ประเภท', 'text-center', true],
            ['location_count', 'location_count', 'จุดเก็บ', 'text-center', true],
            ['remark', 'remark', 'หมายเหตุ', 'text-start', true],
            ['sort', 'sort', 'ลำดับ', 'text-center', true],
        ];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name', 'remark'];
    }

    protected function baseQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return WhWarehouse::query()->withCount(['locations as location_count']);
    }

    protected function filters(): array
    {
        return [['searchType', 'wh_type', 'ทุกประเภท', WhWarehouse::TYPES]];
    }

    protected function applyFilters(\Illuminate\Database\Eloquent\Builder $q): void
    {
        if (isset(WhWarehouse::TYPES[request('wh_type')])) {
            $q->where('wh_type', request('wh_type'));
        }
    }

    protected function decorate($dt): array
    {
        $dt->addColumn('type_label', fn ($r) => WhWarehouse::TYPES[$r->wh_type] ?? '-')
            ->editColumn('remark', fn ($r) => $r->remark ?: '-');

        return [];
    }

    protected function formView(): string
    {
        return 'warehouse.setting.form-warehouse';
    }

    protected function formData(?Model $item): array
    {
        return ['types' => WhWarehouse::TYPES];
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [[
            'code'    => ['required', 'string', 'max:20', Rule::unique('tb_wh_warehouse', 'code')->ignore($item?->id)],
            'name'    => 'required|string|max:100',
            'wh_type' => ['nullable', Rule::in(array_keys(WhWarehouse::TYPES))],
            'remark'  => 'nullable|string|max:255',
        ], [
            'code.required' => 'กรุณากรอกรหัสคลัง',
            'code.unique'   => 'รหัสคลังนี้มีอยู่แล้ว',
            'code.max'      => 'รหัสคลังยาวได้ไม่เกิน 20 ตัวอักษร',
            'name.required' => 'กรุณากรอกชื่อคลัง',
            'wh_type.in'    => 'ประเภทคลังไม่ถูกต้อง',
        ]];
    }

    protected function payload(Request $request, ?Model $item): array
    {
        return [
            'code'    => strtoupper($request->code),
            'name'    => $request->name,
            'wh_type' => $request->wh_type ?: null,
            'remark'  => $request->remark ?: null,
        ];
    }

    protected function deleteError(Model $item): ?string
    {
        if (WhItem::where('warehouse_id', $item->id)->exists()) {
            return 'คลังนี้เป็นคลังเริ่มต้นของสินค้าในทะเบียนอยู่ ลบไม่ได้ — ปิดใช้งานแทน';
        }

        if (DB::table('tb_wh_movement')->where('warehouse_id', $item->id)->exists() || WhAdjust::refers('warehouse_id', $item->id)) {
            return 'คลังนี้มีรายการสต๊อกแล้ว ลบไม่ได้ — ปิดใช้งานแทน';
        }

        $n = WhLocation::where('warehouse_id', $item->id)->count();

        return $n ? "คลังนี้มีจุดเก็บอยู่ {$n} จุด — ลบจุดเก็บก่อน หรือปิดใช้งานคลังแทน" : null;
    }
}
