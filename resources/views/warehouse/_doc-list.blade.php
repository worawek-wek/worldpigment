{{-- รายการเอกสารคลัง ใช้ร่วมหน้ารับ / เบิก / คืน (22/12/2569) — คู่กับ _doc-list-js · ข้อมูลจาก WhDocController
     $labels = WhDocController::labels() · $docButton = ปุ่มมุมขวา (HTML ในโค้ดเท่านั้น) · $types = ตัวเลือกประเภท (ไม่ส่ง = ไม่มีตัวกรอง) --}}
    <div class="card">
        <div class="card-header">
            <div class="row g-2 align-items-center">
                <div class="col-md-3"><input id="f_search" type="text" class="form-control" placeholder="เลขที่ / อ้างอิง / รหัสสินค้า / Lot"></div>
                @isset($types)
                <div class="col-md-2">
                    <select id="f_type" class="form-select">
                        <option value="">ทุกประเภท</option>
                        @foreach ($types as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach
                    </select>
                </div>
                @endisset
                <div class="col-md-2">
                    <select id="f_status" class="form-select">
                        <option value="">ทุกสถานะ</option><option value="posted">{{ $labels['posted'] }}</option><option value="void">ยกเลิก</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <input id="f_from" type="text" class="form-control" placeholder="จากวันที่" aria-label="จากวันที่">
                    <input id="f_to" type="text" class="form-control" placeholder="ถึงวันที่" aria-label="ถึงวันที่">
                </div>
                <div class="col-md-2 text-end">
                    {!! $docButton ?? '' !!}
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table id="docTable" class="table table-striped table-hover w-100 text-nowrap">
                    <thead class="table-light"><tr>
                        <th class="text-center">จัดการ</th><th>เลขที่</th><th>{{ $labels['date'] }}</th><th>ประเภท</th><th>อ้างอิง</th>
                        <th class="text-center">รายการ</th><th class="text-end">มูลค่า</th><th class="text-center">สถานะ</th><th>ผู้บันทึก</th>
                    </tr></thead>
                </table>
            </div>
        </div>
    </div>

<div class="modal fade modalHeadDecor" id="viewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti ti-file-text me-1"></i>รายละเอียดเอกสาร</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="viewBody"></div>
        </div>
    </div>
</div>
