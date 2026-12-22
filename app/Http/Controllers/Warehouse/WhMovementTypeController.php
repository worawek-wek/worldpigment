<?php

namespace App\Http\Controllers\Warehouse;

use App\Models\WhMovementType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * ตั้งค่าคลังสินค้า → ประเภทการเคลื่อนไหว (tb_wh_movement_type) — 21/12/2569
 * ประเภทของระบบ (is_system = Y) แก้ได้แค่ชื่อ / ต้องอนุมัติ / หมายเหตุ / ลำดับ — รหัสและทิศทางคงเดิม
 * ผู้ใช้เพิ่มประเภทเองได้ เช่น เหตุผลการปรับปรุงยอด (ปรับลด — สินค้าเสียหาย)
 */
class WhMovementTypeController extends WarehouseMasterController
{
    protected function slug(): string
    {
        return 'setting-movement';
    }

    protected function modelClass(): string
    {
        return WhMovementType::class;
    }

    protected function columns(): array
    {
        return [
            ['code', 'code', 'รหัส', 'text-start', true],
            ['name', 'name', 'ชื่อประเภท', 'text-start', true],
            ['direction_label', 'direction', 'ทิศทาง', 'text-center', true],
            ['approval_label', 'need_approval', 'ต้องอนุมัติ', 'text-center', true],
            ['sort', 'sort', 'ลำดับ', 'text-center', true],
        ];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name', 'remark'];
    }

    protected function filters(): array
    {
        return [['searchDirection', 'direction', 'ทุกทิศทาง', WhMovementType::DIRECTIONS]];
    }

    protected function applyFilters(Builder $q): void
    {
        if (isset(WhMovementType::DIRECTIONS[request('direction')])) {
            $q->where('direction', request('direction'));
        }
    }

    protected function decorate($dt): array
    {
        $dt->addColumn('direction_label', function ($r) {
            $badge = WhMovementType::DIRECTION_BADGES[$r->direction] ?? 'bg-label-secondary';

            return '<span class="badge ' . $badge . '">' . e(WhMovementType::DIRECTIONS[$r->direction] ?? $r->direction) . '</span>';
        })->addColumn('approval_label', fn ($r) => $r->need_approval === 'Y'
            ? '<span class="badge bg-label-warning">ต้องอนุมัติ</span>'
            : '<span class="text-muted">-</span>');

        return ['direction_label', 'approval_label'];
    }

    protected function deleteError(Model $item): ?string
    {
        return DB::table('tb_wh_doc')->where('movement_code', $item->code)->exists()
            ? 'มีเอกสารใช้ประเภทนี้แล้ว ลบไม่ได้ — ปิดใช้งานแทน'
            : null;
    }

    protected function formView(): string
    {
        return 'warehouse.setting.form-movement';
    }

    protected function formData(?Model $item): array
    {
        return ['directions' => WhMovementType::DIRECTIONS];
    }

    protected function rules(Request $request, ?Model $item): array
    {
        $system = $this->isSystem($item);
        // เอกสารอ้างประเภทด้วยรหัส — มีเอกสารแล้วเปลี่ยนรหัส/ทิศทางไม่ได้
        $locked = fn (string $col) => function ($attr, $value, $fail) use ($item, $col) {
            if ($item && strtoupper((string) $value) !== $item->$col && $this->deleteError($item)) {
                $fail('มีเอกสารใช้ประเภทนี้แล้ว เปลี่ยนรหัสหรือทิศทางไม่ได้');
            }
        };

        return [[
            'code'      => $system ? 'nullable' : ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_\-]+$/', Rule::unique('tb_wh_movement_type', 'code')->ignore($item?->id), $locked('code')],
            'name'      => 'required|string|max:100',
            'direction' => $system ? 'nullable' : ['required', Rule::in(array_keys(WhMovementType::DIRECTIONS)), $locked('direction')],
            'remark'    => 'nullable|string|max:255',
        ], [
            'code.required'      => 'กรุณากรอกรหัส',
            'code.unique'        => 'รหัสนี้มีอยู่แล้ว',
            'code.regex'         => 'รหัสใช้ได้เฉพาะ A-Z 0-9 _ -',
            'name.required'      => 'กรุณากรอกชื่อประเภท',
            'direction.required' => 'กรุณาเลือกทิศทาง',
            'direction.in'       => 'ทิศทางไม่ถูกต้อง',
        ]];
    }

    protected function payload(Request $request, ?Model $item): array
    {
        $system = $this->isSystem($item);

        return [
            'code'          => $system ? $item->code : strtoupper($request->code),
            'name'          => $request->name,
            'direction'     => $system ? $item->direction : $request->direction,
            'need_approval' => $request->has('need_approval') ? 'Y' : 'N',
            'remark'        => $request->remark ?: null,
        ];
    }
}
