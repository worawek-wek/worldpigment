{{-- ตั้งค่าคลังสินค้า → โซน / จุดเก็บ (tb_wh_location) — 21/12/2569 · รหัสจุดเก็บห้ามซ้ำในคลังเดียวกัน --}}
<form id="wh_master_form" autocomplete="off">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    @if ($warehouses->isEmpty())
        <div class="alert alert-warning mb-2">ยังไม่มีคลังสินค้า — เพิ่มที่เมนู "ตั้งค่าคลังสินค้า → คลังสินค้า" ก่อน</div>
    @endif

    <div class="row gx-3 gy-2 mb-2">
        <div class="col-12">
            <label class="form-label" for="wh_warehouse">คลัง <span class="text-danger">*</span></label>
            <select class="form-select" id="wh_warehouse" name="warehouse_id">
                <option value="">- เลือกคลัง -</option>
                @foreach ($warehouses as $w)
                    <option value="{{ $w->id }}" {{ (int) $item?->warehouse_id === (int) $w->id ? 'selected' : '' }}>
                        {{ $w->code }} - {{ $w->name }}{{ $w->is_active === 'Y' ? '' : ' (ปิดใช้งาน)' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-5">
            <label class="form-label" for="wh_zone">โซน</label>
            <input type="text" class="form-control text-uppercase" id="wh_zone" name="zone" value="{{ $item?->zone }}" maxlength="50" list="wh_zone_list">
            <datalist id="wh_zone_list">
                @foreach ($zones as $z)
                    <option value="{{ $z }}">
                @endforeach
            </datalist>
            <small class="text-muted">เช่น A, B, ชั้น 2</small>
        </div>
        <div class="col-7">
            <label class="form-label" for="wh_code">รหัสจุดเก็บ <span class="text-danger">*</span></label>
            <input type="text" class="form-control text-uppercase" id="wh_code" name="code" value="{{ $item?->code }}" maxlength="30">
            <small class="text-muted">เช่น A-01-01</small>
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_name">ชื่อ / รายละเอียด</label>
            <input type="text" class="form-control" id="wh_name" name="name" value="{{ $item?->name }}" maxlength="100">
        </div>
        <div class="col-12">
            <label class="form-label" for="wh_remark">หมายเหตุ</label>
            <input type="text" class="form-control" id="wh_remark" name="remark" value="{{ $item?->remark }}" maxlength="255">
        </div>
    </div>

    @include('warehouse.setting._form-common')
</form>
