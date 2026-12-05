{{-- ฟอร์ม สรุปสาเหตุ (tb_complaint_cause) — 06/12/2569 --}}
<form id="cause_form">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="mb-2">
        <label class="form-label" for="cause_code">Code <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="cause_code" name="code" maxlength="20" value="{{ $item?->code }}">
    </div>

    <div class="mb-2">
        <label class="form-label" for="cause_name">ชื่อ <span class="text-danger">*</span></label>
        <input type="text" class="form-control" id="cause_name" name="name" maxlength="255" value="{{ $item?->name }}">
    </div>

    <div class="mb-2">
        <label class="form-label" for="cause_sort">ลำดับ</label>
        <input type="number" class="form-control" id="cause_sort" name="sort" min="0" value="{{ $item?->sort ?? 0 }}">
        <small class="text-muted">เลขน้อยแสดงก่อนในรายการของฟอร์ม Complaint &amp; NCR</small>
    </div>

    <div class="mb-2">
        <label class="form-label d-block">สถานะการใช้งาน</label>
        <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" id="cause_is_active" name="is_active" value="Y"
                {{ ($item?->is_active ?? 'Y') === 'Y' ? 'checked' : '' }}>
            <label class="form-check-label" for="cause_is_active">เปิดใช้งาน (แสดงในรายการของฟอร์ม)</label>
        </div>
    </div>

    <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary" id="btn_cause_save">
            <i class="ti ti-device-floppy me-1"></i>บันทึก
        </button>
    </div>
</form>
