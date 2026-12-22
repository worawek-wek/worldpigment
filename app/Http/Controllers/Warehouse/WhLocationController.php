<?php

namespace App\Http\Controllers\Warehouse;

use App\Models\WhLocation;
use App\Models\WhWarehouse;
use App\Services\WhAdjust;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** ตั้งค่าคลังสินค้า → โซน / จุดเก็บ (tb_wh_location) — 21/12/2569 · รหัสจุดเก็บห้ามซ้ำในคลังเดียวกัน */
class WhLocationController extends WarehouseMasterController
{
    protected function slug(): string
    {
        return 'setting-location';
    }

    protected function modelClass(): string
    {
        return WhLocation::class;
    }

    protected function columns(): array
    {
        return [
            ['warehouse_label', 'w.code', 'คลัง', 'text-start', true],
            ['zone', 'tb_wh_location.zone', 'โซน', 'text-start', true],
            ['code', 'tb_wh_location.code', 'รหัสจุดเก็บ', 'text-start', true],
            ['name', 'tb_wh_location.name', 'ชื่อ / รายละเอียด', 'text-start', true],
            ['sort', 'tb_wh_location.sort', 'ลำดับ', 'text-center', true],
        ];
    }

    protected function searchColumns(): array
    {
        return ['zone', 'code', 'name', 'remark'];
    }

    protected function baseQuery(): Builder
    {
        return WhLocation::query()
            ->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'tb_wh_location.warehouse_id')
            ->select('tb_wh_location.*', 'w.code as warehouse_code', 'w.name as warehouse_name');
    }

    protected function defaultOrder(Builder $q): void
    {
        $q->orderBy('w.sort')->orderBy('w.code')
            ->orderBy('tb_wh_location.sort')->orderBy('tb_wh_location.zone')->orderBy('tb_wh_location.code');
    }

    protected function filters(): array
    {
        $options = WhWarehouse::orderBy('sort')->orderBy('code')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn ($w) => [$w->id => $w->code . ' - ' . $w->name])->all();

        return [['searchWarehouse', 'warehouse_id', 'ทุกคลัง', $options]];
    }

    protected function applyFilters(Builder $q): void
    {
        if (ctype_digit((string) request('warehouse_id'))) {
            $q->where('tb_wh_location.warehouse_id', (int) request('warehouse_id'));
        }
    }

    protected function decorate($dt): array
    {
        $dt->addColumn('warehouse_label', fn ($r) => trim(($r->warehouse_code ?? '') . ' - ' . ($r->warehouse_name ?? ''), ' -') ?: '-')
            ->editColumn('zone', fn ($r) => $r->zone ?: '-')
            ->editColumn('name', fn ($r) => $r->name ?: '-');

        return [];
    }

    protected function formView(): string
    {
        return 'warehouse.setting.form-location';
    }

    protected function formData(?Model $item): array
    {
        // คลังที่ปิดใช้งานแล้วแต่เป็นคลังเดิมของแถวนี้ ยังต้องอยู่ในตัวเลือก
        $warehouses = WhWarehouse::where('is_active', 'Y')
            ->when($item, fn ($q) => $q->orWhere('id', $item->warehouse_id))
            ->orderBy('sort')->orderBy('code')->get(['id', 'code', 'name', 'is_active']);

        $zones = WhLocation::whereNotNull('zone')->where('zone', '<>', '')
            ->distinct()->orderBy('zone')->pluck('zone');

        return ['warehouses' => $warehouses, 'zones' => $zones];
    }

    protected function deleteError(Model $item): ?string
    {
        return $this->hasMovement($item) ? 'จุดเก็บนี้มีรายการสต๊อกแล้ว ลบไม่ได้ — ปิดใช้งานแทน' : null;
    }

    private function hasMovement(?Model $item): bool
    {
        return $item && (DB::table('tb_wh_movement')->where('warehouse_id', $item->warehouse_id)->where('location_id', $item->id)->exists() || WhAdjust::refers('location_id', $item->id));
    }

    protected function rules(Request $request, ?Model $item): array
    {
        return [[
            'warehouse_id' => ['required', 'integer', Rule::exists('tb_wh_warehouse', 'id'), function ($attr, $value, $fail) use ($item) {
                if ($item && (int) $value !== (int) $item->warehouse_id && $this->hasMovement($item)) {
                    $fail('จุดเก็บนี้มีรายการสต๊อกแล้ว ย้ายไปอยู่คลังอื่นไม่ได้');
                }
            }],
            'zone'         => 'nullable|string|max:50',
            'code'         => [
                'required', 'string', 'max:30',
                Rule::unique('tb_wh_location', 'code')
                    ->where(fn ($q) => $q->where('warehouse_id', (int) $request->warehouse_id))
                    ->ignore($item?->id),
            ],
            'name'   => 'nullable|string|max:100',
            'remark' => 'nullable|string|max:255',
        ], [
            'warehouse_id.required' => 'กรุณาเลือกคลัง',
            'warehouse_id.exists'   => 'ไม่พบคลังที่เลือก',
            'code.required'         => 'กรุณากรอกรหัสจุดเก็บ',
            'code.unique'           => 'รหัสจุดเก็บนี้มีอยู่แล้วในคลังที่เลือก',
            'code.max'              => 'รหัสจุดเก็บยาวได้ไม่เกิน 30 ตัวอักษร',
        ]];
    }

    protected function payload(Request $request, ?Model $item): array
    {
        return [
            'warehouse_id' => (int) $request->warehouse_id,
            'zone'         => $request->zone ? strtoupper($request->zone) : null,
            'code'         => strtoupper($request->code),
            'name'         => $request->name ?: null,
            'remark'       => $request->remark ?: null,
        ];
    }
}
