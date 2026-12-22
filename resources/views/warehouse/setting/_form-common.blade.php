{{-- ส่วนท้ายฟอร์มที่ใช้ร่วมกัน: ลำดับ + สถานะ + ปุ่ม — $item / $system มาจาก WarehouseMasterController::edit() --}}
<div class="row gx-3 gy-2">
    @if ($hasSort)
    <div class="col-6">
        <label class="form-label" for="wh_sort">ลำดับ</label>
        <input type="number" class="form-control" id="wh_sort" name="sort" value="{{ $item?->sort }}" min="0">
        <small class="text-muted">เลขน้อยแสดงก่อน{{ $item ? '' : ' · ว่าง = ต่อท้าย' }}</small>
    </div>
    @endif
    <div class="col-6">
        <label class="form-label d-block">สถานะการใช้งาน</label>
        <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" role="switch" id="wh_is_active" name="is_active" value="Y"
                {{ ($item?->is_active ?? 'Y') === 'Y' ? 'checked' : '' }} {{ $system ? 'disabled' : '' }}>
            <label class="form-check-label" for="wh_is_active">เปิดใช้งาน</label>
        </div>
        @if ($system)
            <small class="text-muted">ข้อมูลของระบบ ปิดใช้งานไม่ได้</small>
        @endif
    </div>
</div>

<div class="d-flex justify-content-end gap-2 mt-3">
    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
    <button type="button" class="btn btn-primary" id="btn_wh_save">
        <i class="ti ti-device-floppy me-1"></i>บันทึก
    </button>
</div>
