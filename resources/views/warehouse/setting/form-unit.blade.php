{{-- ตั้งค่าคลังสินค้า → หน่วยนับ (tb_wh_unit) — 21/12/2569 · KG / BAG เป็นหน่วยของระบบ เปลี่ยนรหัสไม่ได้ --}}
<form id="wh_master_form" autocomplete="off">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="row gx-3 gy-2 mb-2">
        <div class="col-5">
            <label class="form-label" for="wh_code">รหัสหน่วย <span class="text-danger">*</span></label>
            <input type="text" class="form-control text-uppercase {{ $system ? 'bg-light' : '' }}" id="wh_code" name="code"
                value="{{ $item?->code }}" maxlength="20" {{ $system ? 'readonly' : '' }}>
            @if ($system)
                <small class="text-muted">หน่วยของระบบ เปลี่ยนรหัสไม่ได้</small>
            @endif
        </div>
        <div class="col-7">
            <label class="form-label" for="wh_name">ชื่อหน่วย <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="wh_name" name="name" value="{{ $item?->name }}" maxlength="50">
        </div>
        <div class="col-5">
            <label class="form-label" for="wh_decimals">ทศนิยม (ตำแหน่ง)</label>
            <input type="number" class="form-control" id="wh_decimals" name="decimals" value="{{ $item?->decimals ?? 0 }}" min="0" max="6">
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_remark">หมายเหตุ</label>
            <input type="text" class="form-control" id="wh_remark" name="remark" value="{{ $item?->remark }}" maxlength="255">
        </div>
    </div>

    @include('warehouse.setting._form-common')
</form>
