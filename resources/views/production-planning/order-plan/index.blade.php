@extends('./layout/main')


@section('content')
    <style>
        /* สีพื้นหลังคอลัมน์ Inplan (น้ำเงิน) และ Custwant (แดง) — ทั้งหัวตารางและช่องข้อมูล */
        #dataTable th.col-inplan,
        #dataTable td.col-inplan {
            background-color: #cfe2ff !important;
            color: #084298 !important;
        }
        #dataTable th.col-custwant,
        #dataTable td.col-custwant {
            background-color: #f8d7da !important;
            color: #842029 !important;
        }
        /* คอลัมน์ตัวเลข/รหัส ไม่ตัดบรรทัด (16/12/2569 — ปิด responsive แล้ว ตารางเลื่อนซ้าย-ขวาแทน) */
        #dataTable th,
        #dataTable td.op-nowrap {
            white-space: nowrap;
        }
        #dataTable td.op-custname {
            min-width: 180px;
        }
        /* Modal "แผนการผลิต Order" กว้างเกือบเต็มจอ (10/12/2569 ตามที่ผู้ใช้สั่ง — เดิม modal-xl 1140px) */
        #orderPlanModal .modal-dialog {
            max-width: 95vw;
        }
        /* แถบเตือนขาด Semi / วัตถุดิบ ใต้แถวของ Order (10/12/2569) — สีเหลืองแบบรายงานการขาดวัตถุดิบ */
        #dataTable > tbody > tr.op-shortage-row > td {
            background-color: #fff8db !important;
            box-shadow: none !important;
            border-top: 0;
            padding-top: .35rem;
            padding-bottom: .45rem;
            font-size: .85rem;
            color: #6b4e00;
        }
        /* ลายสลับสีนับเฉพาะแถว Order (แถบเตือนที่แทรกไม่นับ) — drawCallback ติด class op-odd ให้แถวคี่ */
        #dataTable.table-striped > tbody > tr:nth-of-type(odd) > * { --bs-table-bg-type: transparent; }
        #dataTable.table-striped > tbody > tr.op-odd > * { --bs-table-bg-type: var(--bs-table-striped-bg); }
        #dataTable tr.op-shortage-row .op-sh-line + .op-sh-line { margin-top: .15rem; }
        #dataTable tr.op-shortage-row .op-sh-item { font-weight: 600; color: #384551; }
        #dataTable tr.op-shortage-row .op-sh-tag { font-weight: 600; }
        /* ฟอร์มออก PDF: flatpickr static:true ห่อ input ด้วย .flatpickr-wrapper (inline-block) — ให้เต็มช่อง (16/12/2569) */
        #orderPlanPdfModal .flatpickr-wrapper { display: block; width: 100%; }
    </style>
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-calendar-stats text-primary"></i>
                                แผนการผลิต Order
                            </h3>

                            <p class="text-muted mb-0">
                                รายการแผนการผลิตหลัก (Order) และรายละเอียดที่เกี่ยวข้อง
                            </p>
                        </div>
                        {{-- 16/12/2569: ออกรายงาน PDF ผังเดียวกับหน้าวางแผน — มีฟอร์มค้นหาของตัวเอง (ตัวกรองตารางนี้ใช้ไม่ได้ เพราะคนละระดับ) --}}
                        {{-- 16/12/2569: ชื่อปุ่ม "ออกรายงาน PDF" → "รายงานแผนการผลิต" · ในหน้าต่างออกได้ทั้ง Excel / PDF --}}
                        <button type="button" class="btn btn-primary" onclick="openOrderPlanPdf()">
                            <i class="ti ti-report me-1"></i>รายงานแผนการผลิต
                        </button>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="col-12 mt-4">
                <div class="card">

                    <div class="card-header">
                        {{-- แถบหัว: ปุ่มพับ/กางตัวกรอง + ล้างตัวกรอง — ค่าเริ่มต้นคือ "ซ่อนไว้" (07/11/2569) --}}
                        @include('production-planning.partials.filter-toggle', ['box' => 'plFilterBox'])
                        <div class="collapse" id="plFilterBox">
                        <div class="pt-3">
                        {{-- แถวที่ 1: ค้นหาข้อความ + แผนก + สถานะปิดงาน --}}
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small mb-1">ค้นหา</label>
                                <input id="searchInput" data-fl-label="ค้นหา" type="text" class="form-control"
                                placeholder="รหัส Order, รหัสลูกค้า, ชื่อลูกค้า, Item No., ชื่อพนักงานผู้รับผิดชอบ">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-1">รหัส Sale</label>
                                <input id="searchSaleno" data-fl-label="รหัส Sale" type="text" class="form-control" placeholder="saleno">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small mb-1">แผนก</label>
                                <select id="searchCompany" class="form-select" data-fl-label="แผนก">
                                    <option value="">ทุกแผนก</option>
                                    @foreach($departments as $department)
                                        <option value="{{ $department->name }}">{{ $department->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            {{-- สถานะปิดงาน (อ้างอิงคอลัมน์ end_order ของ tb_planning_header) — ค่าเริ่มต้น: ยังไม่ปิดงาน --}}
                            <div class="col-md-3">
                                <label class="form-label small mb-1">สถานะปิดorder</label>
                                <select id="searchEndOrder" class="form-select" data-fl-label="สถานะปิด order" data-fl-default="N">
                                    {{-- ใช้ค่า 'all' (ไม่ใช่ค่าว่าง) เพื่อไม่ให้ backend เข้าใจผิดว่าไม่ได้ส่งค่ามา แล้วตกไปใช้ค่าเริ่มต้น --}}
                                    <option value="all">ทั้งหมด</option>
                                    <option value="Y">ปิดงาน</option>
                                    <option value="N" selected>ยังไม่ปิดงาน</option>
                                </select>
                            </div>
                        </div>
                        {{-- แถวที่ 2: ช่วงวันที่ Inplan / Custwant + ล้างตัวกรอง --}}
                        <div class="row g-3 mt-1">
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Inplan (วันเริ่ม – สิ้นสุด)</label>
                                <div class="d-flex gap-1">
                                    <input id="inplanStart" data-fl-label="Inplan ตั้งแต่" type="text" class="form-control flatpickr-date" autocomplete="off" placeholder="วว/ดด/ปปปป" title="Inplan เริ่ม">
                                    <input id="inplanEnd" data-fl-label="Inplan ถึง" type="text" class="form-control flatpickr-date" autocomplete="off" placeholder="วว/ดด/ปปปป" title="Inplan สิ้นสุด">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1">Custwant (วันเริ่ม – สิ้นสุด)</label>
                                <div class="d-flex gap-1">
                                    <input id="custwantStart" data-fl-label="Custwant ตั้งแต่" type="text" class="form-control flatpickr-date" autocomplete="off" placeholder="วว/ดด/ปปปป" title="Custwant เริ่ม">
                                    <input id="custwantEnd" data-fl-label="Custwant ถึง" type="text" class="form-control flatpickr-date" autocomplete="off" placeholder="วว/ดด/ปปปป" title="Custwant สิ้นสุด">
                                </div>
                            </div>
                            {{-- เฉพาะ Order ที่มีรายการ (ยังไม่จบงาน) ขาด Semi / วัตถุดิบ (10/12/2569) --}}
                            <div class="col-md-4">
                                <label class="form-label small mb-1">ขาด Semi / วัตถุดิบ</label>
                                <select id="searchShortage" class="form-select" data-fl-label="ขาด Semi/วัตถุดิบ">
                                    <option value="">ทั้งหมด</option>
                                    <option value="Y">เฉพาะที่ขาด Semi / วัตถุดิบ</option>
                                </select>
                            </div>
                            {{-- ปุ่มล้างตัวกรอง (ไอคอนยางลบ) เดิมตรงนี้ ย้ายไปเป็นปุ่ม "ล้างตัวกรอง" บนแถบหัวแล้ว (07/11/2569) --}}
                        </div>
                        </div>
                        </div>
                        {{-- /#plFilterBox --}}
                    </div>

                    <div class="card-header">
                        <div class="table-responsive">
                            <table id="dataTable" class="table table-striped table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th class="col-1">Manage</th>
                                        <th class="col-1">Orderno</th>
                                        <th class="col-1">Company</th>
                                        <th class="col-1 col-inplan">Inplan</th>
                                        <th class="col-1 col-custwant">Custwant</th>
                                        <th class="col-1">Custno</th>
                                        <th class="col-2">ชื่อลูกค้า</th>
                                        <th class="col-2">Item No</th>
                                        <th class="col-2">สถานะ</th>
                                        <th>นน.PO</th>
                                        <th>นน.ผลิตได้</th>
                                        <th class="col-1">รายการ</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <!-- Order Plan Detail Modal -->
    <div class="modal fade" id="orderPlanModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content" id="result_detail"></div>
        </div>
    </div>

    {{-- ฟอร์มค้นหาสำหรับออกรายงาน PDF (16/12/2569) — ช่องชุดเดียวกับหน้าวางแผนการผลิต ส่งไป production.orderplan.pdf --}}
    <div class="modal fade" id="orderPlanPdfModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti ti-report me-1"></i>รายงานแผนการผลิต</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <div class="alert alert-info py-2 mb-3 small">
                        1 แถว = 1 รายการผลิต · เฉพาะรายการของ Order (ไม่รวมแผน Semi)
                    </div>
                    <div class="row gx-3 gy-2">
                        <div class="col-md-8">
                            <label class="form-label mb-1">ค้นหา</label>
                            <input id="opp_search" type="text" class="form-control" autocomplete="off"
                                placeholder="เลขที่ใบสั่งซื้อ, รหัสลูกค้า, Item No., เลขที่ใบเบิก, เครื่องจักร, พนักงาน">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">สถานะปิดงาน</label>
                            <select id="opp_end_job" class="form-select">
                                <option value="all">ทั้งหมด</option>
                                <option value="Y">ปิดงาน</option>
                                <option value="N" selected>ยังไม่ปิดงาน</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">แผนก</label>
                            <select id="opp_company" class="form-select">
                                <option value="">ทุกแผนก</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department->name }}">{{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">สถานะ</label>
                            {{-- โหลดตามแผนกที่เลือก (production.planning.dept-options) --}}
                            <select id="opp_status" class="form-select" disabled>
                                <option value="">ทุกสถานะ</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">กะการผลิต</label>
                            <select id="opp_work_shift" class="form-select">
                                <option value="">ทุกกะ</option>
                                @foreach(\App\Models\WorkShift::GROUPS as $groupKey => $groupLabel)
                                    <optgroup label="{{ $groupLabel }}">
                                        <option value="__group:{{ $groupKey }}">{{ $groupLabel }} (ทั้งกลุ่ม)</option>
                                        @foreach($work_shift_groups[$groupKey] ?? [] as $shift)
                                            <option value="{{ $shift }}">{{ $shift }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                                @if($work_shift_others->isNotEmpty())
                                    <optgroup label="อื่น ๆ (ปิดใช้งาน/ไม่อยู่ใน master)">
                                        @foreach($work_shift_others as $shift)
                                            <option value="{{ $shift }}">{{ $shift }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                <option value="__none">ยังไม่ระบุกะ</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">ค้นหาตามวันที่</label>
                            <select id="opp_date_field" class="form-select">
                                <option value="inplan">วันที่วางแผนผลิต (Inplan)</option>
                                <option value="custwant">วันที่ต้องการรับ (Custwant)</option>
                                <option value="senddate">วันที่กำหนดทบทวน (senddate)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">วันที่เริ่ม</label>
                            <input id="opp_date_start" type="text" class="form-control" autocomplete="off" placeholder="วว/ดด/ปปปป">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">วันที่สิ้นสุด</label>
                            <input id="opp_date_end" type="text" class="form-control" autocomplete="off" placeholder="วว/ดด/ปปปป">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">วันที่บรรจุ (Packing)</label>
                            <input id="opp_packing_date" type="text" class="form-control" autocomplete="off" placeholder="วว/ดด/ปปปป">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">เวลาบรรจุ เริ่ม</label>
                            <input id="opp_packing_time_start" type="text" class="form-control" autocomplete="off">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">เวลาบรรจุ สิ้นสุด</label>
                            <input id="opp_packing_time_end" type="text" class="form-control" autocomplete="off">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary me-auto" onclick="resetOrderPlanPdf()">
                        <i class="ti ti-eraser me-1"></i>ล้างค่า
                    </button>
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ปิด</button>
                    <button type="button" class="btn btn-success" onclick="printOrderPlanPdf('excel')">
                        <i class="ti ti-file-spreadsheet me-1"></i>ออก Excel
                    </button>
                    <button type="button" class="btn btn-danger" onclick="printOrderPlanPdf('pdf')">
                        <i class="ti ti-file-type-pdf me-1"></i>ออก PDF
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
@include('production-planning.partials.filter-toggle-js')
<script>

    var oTable;
    // ช่องวันที่ทั้งหมด (ใช้ทั้ง init flatpickr และเคลียร์ตอนกดล้าง)
    var DATE_FILTER_SEL = '#inplanStart, #inplanEnd, #custwantStart, #custwantEnd';
    $(document).ready(function () {
        // flatpickr: แสดง d/m/Y เหมือนกันทุกเครื่อง แต่ค่าจริง (input.value) ยังเป็น Y-m-d
        // → ค่าที่ส่งให้ DataTable/server ยังเป็น Y-m-d เหมือนเดิม ไม่ต้องแก้ฝั่ง PHP
        var fpOptions = {
            dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true
        };
        $(DATE_FILTER_SEL).each(function () {
            if (!this._flatpickr) flatpickr(this, fpOptions);
        });

        oTable = $('#dataTable').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            ordering: true,
            lengthChange: false,
            // ปิดการพับคอลัมน์ (16/12/2569 ตามที่ผู้ใช้สั่ง) — เดิมจอแคบแล้วคอลัมน์ท้าย (น้ำหนัก PO / ผลิตได้) ถูกพับลงเป็นบรรทัดย่อย
            // ตอนนี้ทุกคอลัมน์อยู่ในตาราง กว้างเกินจอ = เลื่อนซ้าย-ขวาใน .table-responsive
            responsive: false,
            ajax: {
                url: "{{ route('production.orderplan.datatable') }}",
                data: function(d) {
                    d.search = $('#searchInput').val();
                    d.saleno = $('#searchSaleno').val();
                    d.company = $('#searchCompany').val();
                    // ส่งค่าเสมอ ('all' | 'Y' | 'N') — ถ้าหา element ไม่เจอให้ใช้ค่าเริ่มต้น 'N'
                    d.end_order = $('#searchEndOrder').val() || 'N';
                    d.inplan_start = $('#inplanStart').val();
                    d.inplan_end = $('#inplanEnd').val();
                    d.custwant_start = $('#custwantStart').val();
                    d.custwant_end = $('#custwantEnd').val();
                    d.shortage = $('#searchShortage').val();
                },
                error: function(xhr, error, thrown) {
                    console.error('AJAX Error:', error, thrown);
                }
            },
            columns: [
                // ปุ่มจัดการอยู่ซ้ายสุด (03/12/2569 ตามที่ผู้ใช้สั่ง) — <th> ต้องเรียงตรงกัน
                { 'className': "text-center", data: 'btnedit', name: 'btnedit', orderable: false, searchable: false },
                // คอลัมน์ลำดับ (#, DT_RowIndex) เอาออกแล้ว (03/12/2569 ตามที่ผู้ใช้สั่ง)
                { 'className': "text-center op-nowrap", data: 'orderno', name: 'orderno' },
                { 'className': "text-center", data: 'company', name: 'company' },
                { 'className': "text-center col-inplan", data: 'inplan', name: 'inplan', searchable: false },
                { 'className': "text-center col-custwant", data: 'custwant', name: 'custwant' },
                { 'className': "text-left", data: 'custno', name: 'custno' },
                { 'className': "text-left op-custname", data: 'custname', name: 'custname', searchable: false },
                { 'className': "text-left", data: 'itemno_list', name: 'itemno_list', searchable: false },
                { 'className': "text-left", data: 'status_list', name: 'status_list', searchable: false },
                // นน.PO / นน.ผลิตได้ (16/12/2569) — ผลิตได้: เขียว = ถึง PO แล้ว · แดง = ยังไม่ถึง · "รายการ" อยู่ขวาสุด
                { 'className': "text-end op-nowrap", data: 'netqty_display', name: 'netqty_display', searchable: false },
                { 'className': "text-end op-nowrap", data: 'weight_produced_display', name: 'weight_produced_display', searchable: false },
                { 'className': "text-center", data: 'item_count', name: 'item_count', searchable: false },
            ],
            order: [
                [3, 'desc']  // Inplan (Manage ซ้ายสุด + ไม่มีคอลัมน์ #) ค่าเริ่มต้น: เรียงตาม Inplan ล่าสุด → เก่าสุด
            ],
            // แถบเตือนขาด Semi / วัตถุดิบ ใต้แถว — แทรก <tr> เองหลังวาดเสร็จ (ไม่ใช้ row().child() เพราะ
            // เดิมตารางเปิด responsive ซึ่งใช้ child row — ปิดแล้ว 16/12/2569) · DataTables ล้าง tbody ทุกครั้งที่วาดใหม่
            drawCallback: function () {
                var api = this.api();
                var colspan = api.columns(':visible').count();
                var n = 0;
                api.rows({ page: 'current' }).every(function () {
                    $(this.node()).toggleClass('op-odd', (n++ % 2) === 0);
                    var lines = (this.data() || {}).shortage || [];
                    if (!lines.length) return;
                    $(this.node()).after(opShortageRow(lines, colspan));
                });
            },
            initComplete: function(settings, json) {
                console.log('DataTable loaded');
            }
        });
    });

    function opEsc(s) {
        return $('<div>').text(s == null ? '' : String(s)).html();
    }

    // 1 บรรทัดต่อ 1 รายการที่ขาด: "⚠ เลขที่ใบเบิก · Item No — ขาดวัตถุดิบ: … · ขาด Semi: …"
    function opShortageRow(lines, colspan) {
        var html = lines.map(function (l) {
            var parts = [];
            if (l.material) parts.push('<span class="op-sh-tag">ขาดวัตถุดิบ:</span> ' + opEsc(l.material));
            if (l.semi) parts.push('<span class="op-sh-tag">ขาด Semi:</span> ' + opEsc(l.semi));
            return '<div class="op-sh-line"><i class="ti ti-alert-triangle text-warning me-1"></i>'
                + (l.label ? '<span class="op-sh-item">' + opEsc(l.label) + '</span> — ' : '')
                + parts.join(' · ') + '</div>';
        }).join('');
        return '<tr class="op-shortage-row"><td colspan="' + colspan + '">' + html + '</td></tr>';
    }

    $(document).on('keyup', '#searchInput', function(e){
        e.preventDefault();
        oTable.draw();
    });

    // ค้นหาด้วยรหัส Sale (saleno)
    $(document).on('keyup', '#searchSaleno', function(e){
        e.preventDefault();
        oTable.draw();
    });

    $(document).on('change', '#searchCompany', function(e){
        e.preventDefault();
        oTable.draw();
    });

    // เปลี่ยนสถานะปิดงาน (ทั้งหมด / ปิดงาน / ยังไม่ปิดงาน) → ค้นหาใหม่
    $(document).on('change', '#searchEndOrder, #searchShortage', function(e){
        e.preventDefault();
        oTable.draw();
    });

    // ค้นหาช่วงวันที่ Inplan / Custwant (ปฏิทินเลือกวันเริ่ม–สิ้นสุด)
    $(document).on('change', '#inplanStart, #inplanEnd, #custwantStart, #custwantEnd', function(){
        oTable.draw();
    });

    // แถบตัวกรองแบบพับได้ — ปุ่ม "ล้างตัวกรอง" บนแถบหัวเรียก clearOrderPlanFilters() (07/11/2569)
    $(function () {
        plInitFilterToggle({ box: '#plFilterBox', table: '#dataTable', reset: clearOrderPlanFilters });
    });

    // ล้างตัวกรองทั้งหมด
    function clearOrderPlanFilters(){
        $('#searchInput').val('');
        $('#searchSaleno').val('');
        $('#searchCompany').val('');
        // สถานะปิดงานกลับไปที่ค่าเริ่มต้น (ยังไม่ปิดงาน)
        $('#searchEndOrder').val('N');
        $('#searchShortage').val('');
        // ช่องวันที่เป็น flatpickr → เคลียร์ผ่าน instance; clear(false) กัน redraw ซ้ำ แล้ว draw ครั้งเดียว
        $(DATE_FILTER_SEL).each(function () {
            if (this._flatpickr) this._flatpickr.clear(false); else this.value = '';
        });
        oTable.draw();
    }

    $(document).on('click', '.btn_view', function(e){
        e.preventDefault();
        let planning_header_id = $(this).data('planning_header_id');
        $.ajax({
            type: 'GET',
            url: '{{ route("production.orderplan.detail") }}',
            dataType: 'json',
            cache: false,
            data: {
                planning_header_id: planning_header_id
            },
            success: function(response) {
                if (response.status == 200) {
                    $('#result_detail').html(response.data);
                    // ใช้ getOrCreateInstance กันสร้าง instance/backdrop ซ้อนเมื่อกดเปิดรัว ๆ (พื้นดำค้าง)
                    var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('orderPlanModal'));
                    modal.show();
                }
            },
            error: function(response) {
                console.log("error", response.responseJSON);
            }
        });
    });

    // ── ฟอร์มค้นหาสำหรับออกรายงาน PDF (16/12/2569) ──
    // ช่องชุดเดียวกับหน้าวางแผนการผลิต แยกจากตัวกรองตาราง Order Plan (คนละระดับ: รายการ vs Order)
    var OPP_DATE_SEL = '#opp_date_start, #opp_date_end, #opp_packing_date';
    var OPP_TIME_SEL = '#opp_packing_time_start, #opp_packing_time_end';
    var oppReady = false;

    function initOrderPlanPdfForm() {
        if (oppReady) return;
        oppReady = true;
        // static:true = ปฏิทินอยู่ใน modal (ไม่ไปอยู่ใต้ backdrop และไม่ชน focus trap ของ modal)
        var dateOpts = { dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true, static: true };
        var timeOpts = {
            enableTime: true, noCalendar: true, time_24hr: true, dateFormat: 'H:i',
            allowInput: true, disableMobile: true, static: true,
            plugins: (typeof scrollPlugin === 'function') ? [scrollPlugin()] : []
        };
        $(OPP_DATE_SEL).each(function () { flatpickr(this, dateOpts); });
        $(OPP_TIME_SEL).each(function () { flatpickr(this, timeOpts); });
    }

    function openOrderPlanPdf() {
        initOrderPlanPdfForm();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('orderPlanPdfModal')).show();
    }

    function resetOrderPlanPdf() {
        $('#opp_search').val('');
        $('#opp_end_job').val('N');
        $('#opp_company').val('');
        $('#opp_status').prop('disabled', true).html('<option value="">ทุกสถานะ</option>');
        $('#opp_work_shift').val('');
        $('#opp_date_field').val('inplan');
        $(OPP_DATE_SEL + ', ' + OPP_TIME_SEL).each(function () {
            if (this._flatpickr) this._flatpickr.clear(false); else $(this).val('');
        });
    }

    // เปลี่ยนแผนก → โหลดสถานะของแผนกนั้น (endpoint เดียวกับหน้าวางแผน)
    $(document).on('change', '#opp_company', function () {
        var company = $(this).val() || '';
        var $status = $('#opp_status');
        $status.prop('disabled', true).html('<option value="">ทุกสถานะ</option>');
        if (company === '') return;

        $.ajax({
            type: 'GET', url: '{{ route('production.planning.dept-options') }}', dataType: 'json',
            data: { company: company },
            success: function (res) {
                var opts = '<option value="">ทุกสถานะ</option>';
                (res.statuses || []).forEach(function (s) {
                    var name = $('<div>').text(s.name == null ? '' : s.name).html();
                    opts += '<option value="' + name + '">' + name + '</option>';
                });
                $status.html(opts).prop('disabled', false);
            },
            error: function () {
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: 'โหลดสถานะของแผนกไม่สำเร็จ กรุณาลองใหม่' });
            }
        });
    });

    // kind: 'pdf' = เปิดแท็บใหม่ · 'excel' = ดาวน์โหลดไฟล์ .xls (ข้อมูลชุดเดียวกัน)
    function printOrderPlanPdf(kind) {
        // ชื่อพารามิเตอร์ตรงกับ ProductionPlanController::dataQuery()
        var params = {
            search:             $('#opp_search').val() || '',
            company:            $('#opp_company').val() || '',
            planning_status:    $('#opp_status').val() || '',
            work_shift:         $('#opp_work_shift').val() || '',
            end_job:            $('#opp_end_job').val() || 'N',
            date_field:         $('#opp_date_field').val() || 'inplan',
            date_start:         $('#opp_date_start').val() || '',
            date_end:           $('#opp_date_end').val() || '',
            packing_date:       $('#opp_packing_date').val() || '',
            packing_time_start: $('#opp_packing_time_start').val() || '',
            packing_time_end:   $('#opp_packing_time_end').val() || ''
        };
        var qs = $.param(params);
        if (kind === 'excel') {
            window.location.href = '{{ route('production.orderplan.excel') }}?' + qs;
        } else {
            window.open('{{ route('production.orderplan.pdf') }}?' + qs, '_blank');
        }
    }

    $(document).on('keydown', '#opp_search', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); printOrderPlanPdf('pdf'); }
    });

</script>
@endsection
