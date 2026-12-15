{{-- ฟอร์มเพิ่ม/แก้ไขราคาทุน (pdprice) — โหลดผ่าน AJAX เข้า modal 15/12/2569 --}}
<form id="pdprice_form" class="of-form" style="--of-lw: 110px">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="row gx-3 gy-2 mb-3">
        <div class="col-md-6 of-row">
            <label class="form-label" for="pp_PdCode">
                รหัสสินค้า <span class="text-danger">*</span>
            </label>
            <div class="of-ctl">
                <input type="text" class="form-control text-uppercase" id="pp_PdCode" name="PdCode"
                    value="{{ $item?->PdCode }}" maxlength="17" autocomplete="off">
                <div class="form-text">สูงสุด 17 ตัวอักษร · ห้ามซ้ำ</div>
            </div>
        </div>

        <div class="col-md-6 of-row">
            <label class="form-label" for="pp_Price">
                ราคาทุน <span class="text-danger">*</span>
            </label>
            <div class="of-ctl">
                <input type="text" class="form-control text-end js-comma" id="pp_Price" name="Price"
                    data-decimals="4" inputmode="decimal" autocomplete="off"
                    value="{{ $item?->Price !== null && $item ? number_format((float) $item->Price, 4) : '' }}">
                <div class="form-text">บาท/กก. · ทศนิยมได้ 4 ตำแหน่ง</div>
            </div>
        </div>
    </div>

    <div class="alert alert-warning py-2 small mb-3">
        <i class="ti ti-alert-triangle me-1"></i>
        ราคาทุนเป็นตัวตั้งต้นของ <strong>ราคาขาย 1 / 2 / 3</strong> ทั้งระบบ —
        แก้แล้วราคาในใบสั่งซื้อ ฟอร์มขออนุมัติราคา หน้ากำหนดราคา และด่านราคาตอนบันทึกใบสั่งซื้อเปลี่ยนทันที
    </div>

    <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary" id="btn_pdprice_save">
            <i class="ti ti-device-floppy me-1"></i>บันทึก
        </button>
    </div>
</form>
