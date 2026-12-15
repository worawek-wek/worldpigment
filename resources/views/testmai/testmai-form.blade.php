{{-- ฟอร์มเพิ่ม/แก้ไขใบเทส (access_testmai) — โหลดผ่าน AJAX เข้า modal 15/12/2569 --}}
@php
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
    $n = fn ($v) => $v !== null && $v !== '' ? number_format((float) $v, 4) : '';
@endphp
<form id="testmai_form" class="of-form" style="--of-lw: 120px">
    @csrf
    <input type="hidden" name="id" value="{{ $item?->id }}">

    <div class="row gx-3 gy-2">
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_TestNo">Test No. <span class="text-danger">*</span></label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_TestNo" name="TestNo" value="{{ $item?->TestNo }}" maxlength="20" autocomplete="off">
                <div class="form-text">เช่น 26/0055/1 · ห้ามซ้ำ</div>
            </div>
        </div>
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_Tdate">วันที่</label>
            <div class="of-ctl">
                <input type="text" class="form-control tm-datepicker" id="tm_Tdate" name="Tdate" value="{{ $d($item?->Tdate) }}" autocomplete="off">
            </div>
        </div>

        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_Lotno">Lot Test</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_Lotno" name="Lotno" value="{{ $item?->Lotno }}" maxlength="15" autocomplete="off">
            </div>
        </div>
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_Matcher">ผู้เทียบสี</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_Matcher" name="Matcher" value="{{ $item?->Matcher }}" maxlength="20" autocomplete="off">
            </div>
        </div>

        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_CCode">รหัสลูกค้า</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_CCode" name="CCode" value="{{ $item?->CCode }}" maxlength="6" autocomplete="off">
            </div>
        </div>
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_CName">ชื่อลูกค้า</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_CName" name="CName" value="{{ $item?->CName }}" maxlength="25" autocomplete="off">
            </div>
        </div>

        <div class="col-12 of-row">
            <label class="form-label" for="tm_TDecs">Sample (TDecs)</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_TDecs" name="TDecs" value="{{ $item?->TDecs }}" maxlength="60" autocomplete="off">
            </div>
        </div>

        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_Resin">Resin (Match)</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_Resin" name="Resin" value="{{ $item?->Resin }}" maxlength="60" autocomplete="off">
            </div>
        </div>
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_CResin">Resin ลูกค้าใช้</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_CResin" name="CResin" value="{{ $item?->CResin }}" maxlength="50" autocomplete="off">
            </div>
        </div>

        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_SPdCode">SPdCode</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_SPdCode" name="SPdCode" value="{{ $item?->SPdCode }}" maxlength="2" autocomplete="off">
                <div class="form-text">2 ตัว — ใช้เลือกเงื่อนไขราคาที่จอ Test Price</div>
            </div>
        </div>
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_SCode">SCode</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_SCode" name="SCode" value="{{ $item?->SCode }}" maxlength="2" autocomplete="off">
            </div>
        </div>

        <div class="col-md-4 of-row">
            <label class="form-label" for="tm_TQty">TQty</label>
            <div class="of-ctl">
                <input type="text" class="form-control text-end js-comma" id="tm_TQty" name="TQty" data-decimals="4" inputmode="decimal" value="{{ $n($item?->TQty) }}" autocomplete="off">
            </div>
        </div>
        <div class="col-md-4 of-row">
            <label class="form-label" for="tm_TNet">TNet (ต้นทุน)</label>
            <div class="of-ctl">
                <input type="text" class="form-control text-end js-comma" id="tm_TNet" name="TNet" data-decimals="4" inputmode="decimal" value="{{ $n($item?->TNet) }}" autocomplete="off">
            </div>
        </div>
        <div class="col-md-4 of-row">
            <label class="form-label" for="tm_PRICE1">PRICE1</label>
            <div class="of-ctl">
                <input type="text" class="form-control text-end js-comma" id="tm_PRICE1" name="PRICE1" data-decimals="4" inputmode="decimal" value="{{ $n($item?->PRICE1) }}" autocomplete="off">
            </div>
        </div>

        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_App">อนุมัติ</label>
            <div class="of-ctl d-flex align-items-center">
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" id="tm_App" name="App" value="1" @checked((string) $item?->App === '1')>
                    <label class="form-check-label" for="tm_App">อนุมัติแล้ว</label>
                </div>
            </div>
        </div>
        <div class="col-md-6 of-row">
            <label class="form-label" for="tm_AppDate">วันที่อนุมัติ</label>
            <div class="of-ctl">
                <input type="text" class="form-control tm-datepicker" id="tm_AppDate" name="AppDate" value="{{ $d($item?->AppDate) }}" autocomplete="off">
            </div>
        </div>

        <div class="col-12 of-row">
            <label class="form-label">มาตรฐาน</label>
            <div class="of-ctl d-flex flex-wrap gap-3 align-items-center">
                @foreach (\App\Models\TestMai::FLAGS as $col => $label)
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" id="tm_{{ $col }}" name="{{ $col }}" value="1" @checked((string) $item?->{$col} === '1')>
                        <label class="form-check-label" for="tm_{{ $col }}">{{ $label }}</label>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="col-12 of-row">
            <label class="form-label" for="tm_Othe">อื่น ๆ</label>
            <div class="of-ctl">
                <input type="text" class="form-control" id="tm_Othe" name="Othe" value="{{ $item?->Othe }}" maxlength="40" autocomplete="off">
            </div>
        </div>
    </div>

    <div class="alert alert-warning py-2 small my-3">
        <i class="ti ti-alert-triangle me-1"></i>
        จอ <strong>Test Price</strong> ในหน้ากำหนดราคา ใช้ <strong>SPdCode</strong> + <strong>TNet</strong> ของใบเทสนี้คิดราคา 1 / 2 / 3 — แก้แล้วเปลี่ยนทันที
    </div>

    <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
        <button type="button" class="btn btn-primary" id="btn_testmai_save">
            <i class="ti ti-device-floppy me-1"></i>บันทึก
        </button>
    </div>
</form>
