{{-- ตั้งค่าคลังสินค้า → ทะเบียนสินค้า / วัตถุดิบ (tb_wh_item) — 22/12/2569 --}}
@php
    $trim = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $unitId = $item?->unit_id ?? $units->firstWhere('code', 'KG')?->id;
@endphp
<form id="wh_master_form" autocomplete="off">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="row gx-3 gy-2 mb-2">
        <div class="col-6">
            <label class="form-label" for="wh_code">รหัส <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="wh_code" name="code" value="{{ $item?->code }}" maxlength="50" {{ $item ? '' : 'data-lookup=1' }}>
            <small id="wh_code_msg" class="text-muted">{{ $item ? '' : 'พิมพ์รหัสเดิม ระบบจะเติมชื่อให้' }}</small>
        </div>
        <div class="col-6">
            <label class="form-label" for="wh_type">ประเภท <span class="text-danger">*</span></label>
            <select class="form-select" id="wh_type" name="item_type">
                <option value="">- เลือกประเภท -</option>
                @foreach (\App\Models\WhItem::TYPES as $k => $label)
                    <option value="{{ $k }}" {{ $item?->item_type === $k ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_name">ชื่อ <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="wh_name" name="name" value="{{ $item?->name }}" maxlength="255">
        </div>
        <div class="col-6">
            <label class="form-label" for="wh_unit">หน่วยหลัก <span class="text-danger">*</span></label>
            <select class="form-select" id="wh_unit" name="unit_id">
                @foreach ($units as $u)
                    <option value="{{ $u->id }}" {{ (int) $unitId === (int) $u->id ? 'selected' : '' }}>{{ $u->name }} ({{ $u->code }})</option>
                @endforeach
            </select>
            <small class="text-muted">หน่วยที่ใช้เก็บยอดสต๊อก</small>
        </div>
        <div class="col-6">
            <label class="form-label" for="wh_bag">น้ำหนักต่อถุง (กก.)</label>
            <input type="text" inputmode="decimal" class="form-control js-comma" data-decimals="3" id="wh_bag" name="bag_weight" value="{{ $trim($item?->bag_weight) }}">
            <small class="text-muted">ว่าง = ไม่นับเป็นถุง</small>
        </div>
        <div class="col-6">
            <label class="form-label" for="wh_warehouse">คลังเริ่มต้น</label>
            <select class="form-select" id="wh_warehouse" name="warehouse_id">
                <option value="">- ไม่ระบุ -</option>
                @foreach ($warehouses as $w)
                    <option value="{{ $w->id }}" {{ (int) $item?->warehouse_id === (int) $w->id ? 'selected' : '' }}>{{ $w->code }} - {{ $w->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6">
            <label class="form-label" for="wh_min">จุดเตือนของใกล้หมด</label>
            <input type="text" inputmode="decimal" class="form-control js-comma" data-decimals="3" id="wh_min" name="min_stock" value="{{ $trim($item?->min_stock) }}">
            <small class="text-muted">ตามหน่วยหลัก · ว่าง = ไม่เตือน</small>
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_remark">หมายเหตุ</label>
            <input type="text" class="form-control" id="wh_remark" name="remark" value="{{ $item?->remark }}" maxlength="255">
        </div>
        <div class="col-12 small text-muted">
            ราคาทุนปัจจุบัน (เมนูราคาทุน): <span id="wh_cost" class="fw-semibold">{{ $cost === null ? '-' : number_format($cost, 2) }}</span>
        </div>
    </div>

    @include('warehouse.setting._form-common')
</form>
