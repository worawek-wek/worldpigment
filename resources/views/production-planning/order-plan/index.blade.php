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

</script>
@endsection
