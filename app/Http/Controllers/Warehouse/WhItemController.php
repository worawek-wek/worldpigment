<?php

namespace App\Http\Controllers\Warehouse;

use App\Models\WhItem;
use App\Models\WhUnit;
use App\Models\WhWarehouse;
use App\Services\AccessControl;
use App\Services\WhItemSource;
use App\Support\LegacyCharset;
use App\Services\WhAdjust;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * ตั้งค่าคลังสินค้า → ทะเบียนสินค้า / วัตถุดิบ (tb_wh_item) — 22/12/2569
 * เพิ่มเองทีละรหัส หรือดึงจากตารางเดิม (WhItemSource) แบบเลือกเอง
 */
class WhItemController extends WarehouseMasterController
{
    protected bool $hasSort = false;

    protected function slug(): string
    {
        return 'setting-item';
    }

    protected function modelClass(): string
    {
        return WhItem::class;
    }

    protected function columns(): array
    {
        return [
            ['code', 'tb_wh_item.code', 'รหัส', 'text-start', true],
            ['name', 'tb_wh_item.name', 'ชื่อ', 'text-start', true],
            ['type_label', 'tb_wh_item.item_type', 'ประเภท', 'text-center', true],
            ['unit_name', 'u.name', 'หน่วยหลัก', 'text-center', true],
            ['bag_weight', 'tb_wh_item.bag_weight', 'กก./ถุง', 'text-end', true],
            ['warehouse_code', 'w.code', 'คลังเริ่มต้น', 'text-center', true],
            ['min_stock', 'tb_wh_item.min_stock', 'จุดเตือน', 'text-end', true],
            ['cost', 'cost', 'ราคาทุน (ปัจจุบัน)', 'text-end', false],
        ];
    }

    protected function searchColumns(): array
    {
        return ['code', 'name', 'remark'];
    }

    protected function baseQuery(): Builder
    {
        return WhItem::query()
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'tb_wh_item.unit_id')
            ->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'tb_wh_item.warehouse_id')
            ->select('tb_wh_item.*', 'u.name as unit_name', 'w.code as warehouse_code')
            ->selectRaw('(SELECT p.Price FROM pdprice p WHERE p.PdCode = ' . LegacyCharset::sql('tb_wh_item.code') . ' LIMIT 1) as cost');
    }

    protected function defaultOrder(Builder $q): void
    {
        $q->orderBy('tb_wh_item.code');
    }

    protected function filters(): array
    {
        return [['searchType', 'item_type', 'ทุกประเภท', WhItem::TYPES]];
    }

    protected function applyFilters(Builder $q): void
    {
        if (isset(WhItem::TYPES[request('item_type')])) {
            $q->where('tb_wh_item.item_type', request('item_type'));
        }
    }

    protected function decorate($dt): array
    {
        $dt->addColumn('type_label', fn ($r) => '<span class="badge ' . (WhItem::TYPE_BADGES[$r->item_type] ?? 'bg-label-secondary') . '">'
                . e(WhItem::TYPES[$r->item_type] ?? $r->item_type) . '</span>')
            ->editColumn('unit_name', fn ($r) => $r->unit_name ?: '-')
            ->editColumn('warehouse_code', fn ($r) => $r->warehouse_code ?: '-')
            ->editColumn('bag_weight', fn ($r) => self::num($r->bag_weight))
            ->editColumn('min_stock', fn ($r) => self::num($r->min_stock))
            ->editColumn('cost', fn ($r) => $r->cost === null ? '-' : number_format((float) $r->cost, 2));

        return ['type_label'];
    }

    /** ตัวเลขไม่เกิน 3 ตำแหน่ง ตัดศูนย์ท้าย · ว่าง = "-" */
    private static function num($v): string
    {
        return $v === null ? '-' : rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    }

    protected function indexData(): array
    {
        return [
            'toolbarView' => 'warehouse.setting.item-toolbar',
            'extraView'   => 'warehouse.setting.item-import',
            'sources'     => WhItemSource::SOURCES,
            'types'       => WhItem::TYPES,
        ];
    }

    protected function formView(): string
    {
        return 'warehouse.setting.form-item';
    }

    protected function formData(?Model $item): array
    {
        // ตัวเลือกที่ปิดใช้งานแล้วแต่เป็นค่าเดิมของแถวนี้ ยังต้องอยู่ในรายการ
        return [
            'units' => WhUnit::where('is_active', 'Y')
                ->when($item, fn ($q) => $q->orWhere('id', $item->unit_id))
                ->orderBy('sort')->get(['id', 'code', 'name']),
            'warehouses' => WhWarehouse::where('is_active', 'Y')
                ->when($item?->warehouse_id, fn ($q) => $q->orWhere('id', $item->warehouse_id))
                ->orderBy('sort')->orderBy('code')->get(['id', 'code', 'name']),
            'cost' => $item ? WhItemSource::cost($item->code) : null,
        ];
    }

    protected function deleteError(Model $item): ?string
    {
        return $this->hasMovement($item) ? 'รหัสนี้มีรายการสต๊อกแล้ว ลบไม่ได้ — ปิดใช้งานแทน' : null;
    }

    private function hasMovement(?Model $item): bool
    {
        return $item && (DB::table('tb_wh_doc_line')->where('item_id', $item->id)->exists() || WhAdjust::refers('item_id', $item->id));
    }

    protected function rules(Request $request, ?Model $item): array
    {
        // ช่องตัวเลขใส่คอมมาได้ (js-comma) — ถอดก่อนตรวจ
        foreach (['bag_weight', 'min_stock'] as $f) {
            if (is_string($request->$f)) {
                $request->merge([$f => str_replace(',', '', $request->$f)]);
            }
        }

        return [[
            'code'         => ['required', 'string', 'max:50', Rule::unique('tb_wh_item', 'code')->ignore($item?->id)],
            'name'         => 'required|string|max:255',
            'item_type'    => ['required', Rule::in(array_keys(WhItem::TYPES))],
            'unit_id'      => ['required', 'integer', Rule::exists('tb_wh_unit', 'id'), function ($attr, $value, $fail) use ($item) {
                // ยอดเก่าเก็บตามหน่วยเดิม เปลี่ยนหน่วย = ยอดผิดทันที
                if ($item && (int) $value !== (int) $item->unit_id && $this->hasMovement($item)) {
                    $fail('รหัสนี้มีรายการสต๊อกแล้ว เปลี่ยนหน่วยหลักไม่ได้');
                }
            }],
            'bag_weight'   => 'nullable|numeric|gt:0|max:99999999',
            'warehouse_id' => ['nullable', 'integer', Rule::exists('tb_wh_warehouse', 'id')],
            'min_stock'    => 'nullable|numeric|min:0|max:99999999999',
            'remark'       => 'nullable|string|max:255',
        ], [
            'code.required'      => 'กรุณากรอกรหัส',
            'code.unique'        => 'รหัสนี้มีในทะเบียนแล้ว',
            'code.max'           => 'รหัสยาวได้ไม่เกิน 50 ตัวอักษร',
            'name.required'      => 'กรุณากรอกชื่อ',
            'item_type.required' => 'กรุณาเลือกประเภท',
            'item_type.in'       => 'ประเภทไม่ถูกต้อง',
            'unit_id.required'   => 'กรุณาเลือกหน่วยหลัก',
            'unit_id.exists'     => 'ไม่พบหน่วยที่เลือก',
            'warehouse_id.exists' => 'ไม่พบคลังที่เลือก',
            'bag_weight.numeric' => 'น้ำหนักต่อถุงต้องเป็นตัวเลข',
            'bag_weight.gt'      => 'น้ำหนักต่อถุงต้องมากกว่า 0',
            'min_stock.numeric'  => 'จุดเตือนต้องเป็นตัวเลข',
            'min_stock.min'      => 'จุดเตือนต้องไม่ติดลบ',
        ]];
    }

    protected function payload(Request $request, ?Model $item): array
    {
        $num = fn ($v) => ($v === null || $v === '') ? null : (float) $v;

        return [
            'code'         => $request->code,   // ไม่แปลงตัวพิมพ์ ให้ตรงกับรหัสในระบบเดิม
            'name'         => $request->name,
            'item_type'    => $request->item_type,
            'unit_id'      => (int) $request->unit_id,
            'bag_weight'   => $num($request->bag_weight),
            'warehouse_id' => $request->warehouse_id ?: null,
            'min_stock'    => $num($request->min_stock),
            'remark'       => $request->remark ?: null,
        ];
    }

    // ───────────────────────── ดึงจากตารางเดิม ─────────────────────────

    /** เติมฟอร์มเมื่อพิมพ์รหัส: ชื่อ / น้ำหนักต่อถุง / ราคาทุน จากตารางเดิม */
    public function lookup(Request $request)
    {
        $code = trim((string) $request->code);

        return response()->json($code === ''
            ? ['found' => false]
            : WhItemSource::lookup($code) + ['exists' => WhItem::where('code', $code)->exists()]);
    }

    /** ตรวจที่มา + รหัสขึ้นต้น — คืนข้อความผิดพลาด หรือ null */
    private function sourceError(string $source, string $prefix): ?string
    {
        if (!isset(WhItemSource::SOURCES[$source])) {
            return 'กรุณาเลือกที่มาของรหัส';
        }
        if ($source === 'pdprice' && mb_strlen($prefix) < 2) {
            return 'ตารางราคาทุนมีรหัสจำนวนมาก กรุณาระบุรหัสขึ้นต้นอย่างน้อย 2 ตัว';
        }

        return null;
    }

    /** รายการรหัสที่ยังไม่อยู่ในทะเบียน (ให้ผู้ใช้เลือกก่อนนำเข้า) */
    public function importList(Request $request)
    {
        $source = (string) $request->source;
        $prefix = trim((string) $request->prefix);
        if ($error = $this->sourceError($source, $prefix)) {
            return response()->json(['status' => 422, 'message' => $error]);
        }

        return response()->json(['status' => 200, 'limit' => WhItemSource::LIMIT] + WhItemSource::candidates($source, $prefix));
    }

    /**
     * นำรหัสที่เลือกเข้าทะเบียน · items = JSON [{code, type}] (ส่งเป็นก้อนเดียว — เลี่ยง max_input_vars)
     * ชื่อ / น้ำหนักต่อถุง อ่านจากตารางเดิมใหม่ ไม่เชื่อค่าจากจอ · รหัสที่มีแล้วข้าม ไม่ทับ
     */
    public function import(Request $request)
    {
        $source = (string) $request->source;
        $prefix = trim((string) $request->prefix);
        if ($error = $this->sourceError($source, $prefix)) {
            return response()->json(['status' => 422, 'message' => $error]);
        }

        $picked = [];
        foreach ((array) json_decode((string) $request->items, true) as $r) {
            if (is_array($r) && isset($r['code'], $r['type']) && isset(WhItem::TYPES[$r['type']])) {
                $picked['#' . $r['code']] = $r['type'];
            }
        }
        if (!$picked) {
            return response()->json(['status' => 422, 'message' => 'ยังไม่ได้เลือกรหัสที่จะนำเข้า']);
        }

        $unitId = WhUnit::where('code', 'KG')->value('id');
        $userId = AccessControl::currentAccount()?->id;
        $now = now();
        $rows = [];
        foreach (WhItemSource::candidates($source, $prefix)['items'] as $c) {
            if (!isset($picked['#' . $c['code']])) {
                continue;
            }
            $rows[] = [
                'code' => $c['code'], 'name' => mb_substr($c['name'], 0, 255),
                'item_type' => $picked['#' . $c['code']], 'unit_id' => $unitId, 'bag_weight' => $c['bag_weight'],
                'source' => $source, 'is_active' => 'Y',
                'created_by' => $userId, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        $added = DB::transaction(function () use ($rows) {
            $n = 0;
            foreach (array_chunk($rows, 500) as $chunk) {
                $n += DB::table('tb_wh_item')->insertOrIgnore($chunk);
            }

            return $n;
        });
        $skipped = count($picked) - $added;

        return response()->json([
            'status'  => 200,
            'added'   => $added,
            'message' => 'นำเข้า ' . number_format($added) . ' รหัส'
                . ($skipped > 0 ? ' · ข้าม ' . number_format($skipped) . ' รหัส (มีในทะเบียนแล้ว หรือไม่พบในตารางเดิม)' : ''),
        ]);
    }
}
