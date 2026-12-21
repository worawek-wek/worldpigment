{{-- ตั้งค่าคลังสินค้า → คลังสินค้า (tb_wh_warehouse) — 21/12/2569 --}}
<form id="wh_master_form" autocomplete="off">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="row gx-3 gy-2 mb-2">
        <div class="col-5">
            <label class="form-label" for="wh_code">รหัสคลัง <span class="text-danger">*</span></label>
            <input type="text" class="form-control text-uppercase" id="wh_code" name="code" value="{{ $item?->code }}" maxlength="20">
            <small class="text-muted">เช่น WH1, WH3, SMS</small>
        </div>
        <div class="col-7">
            <label class="form-label" for="wh_name">ชื่อคลัง <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="wh_name" name="name" value="{{ $item?->name }}" maxlength="100">
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_type">ประเภทคลัง</label>
            <select class="form-select" id="wh_type" name="wh_type">
                <option value="">- ไม่ระบุ -</option>
                @foreach ($types as $key => $label)
                    <option value="{{ $key }}" {{ $item?->wh_type === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_remark">หมายเหตุ</label>
            <input type="text" class="form-control" id="wh_remark" name="remark" value="{{ $item?->remark }}" maxlength="255">
        </div>
    </div>

    @include('warehouse.setting._form-common')
</form>
