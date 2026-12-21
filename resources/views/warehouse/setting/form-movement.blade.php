{{-- ตั้งค่าคลังสินค้า → ประเภทการเคลื่อนไหว (tb_wh_movement_type) — 21/12/2569
     ประเภทของระบบ: รหัส + ทิศทาง แก้ไม่ได้ (server คงค่าเดิม) --}}
<form id="wh_master_form" autocomplete="off">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="row gx-3 gy-2 mb-2">
        <div class="col-5">
            <label class="form-label" for="wh_code">รหัส <span class="text-danger">*</span></label>
            <input type="text" class="form-control text-uppercase {{ $system ? 'bg-light' : '' }}" id="wh_code" name="code"
                value="{{ $item?->code }}" maxlength="20" {{ $system ? 'readonly' : '' }}>
            <small class="text-muted">{{ $system ? 'ประเภทของระบบ เปลี่ยนรหัสไม่ได้' : 'A-Z 0-9 _ - เช่น ADJ_DAMAGE' }}</small>
        </div>
        <div class="col-7">
            <label class="form-label" for="wh_name">ชื่อประเภท <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="wh_name" name="name" value="{{ $item?->name }}" maxlength="100">
        </div>
        <div class="col-7">
            <label class="form-label" for="wh_direction">ทิศทาง <span class="text-danger">*</span></label>
            <select class="form-select" id="wh_direction" name="direction" {{ $system ? 'disabled' : '' }}>
                <option value="">- เลือก -</option>
                @foreach ($directions as $key => $label)
                    <option value="{{ $key }}" {{ $item?->direction === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-5">
            <label class="form-label d-block">การอนุมัติ</label>
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" id="wh_need_approval" name="need_approval" value="Y"
                    {{ $item?->need_approval === 'Y' ? 'checked' : '' }}>
                <label class="form-check-label" for="wh_need_approval">ต้องอนุมัติก่อนมีผล</label>
            </div>
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_remark">หมายเหตุ</label>
            <input type="text" class="form-control" id="wh_remark" name="remark" value="{{ $item?->remark }}" maxlength="255">
        </div>
    </div>

    @include('warehouse.setting._form-common')
</form>
