@extends('./layout/main')


@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-calendar-stats text-primary"></i>
                                จัดการใบคำสั่งซื้อ
                            </h3>

                            <p class="text-muted mb-0">
                                ข้อมูลการสั่งซื้อและสร้างแผนการผลิต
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
                        <div class="row g-3 align-items-center">
                            <div class="col-md-3">
                                <input id="searchInput" data-fl-label="ค้นหา" type="text" class="form-control"
                                placeholder="ค้นหาเลขที่ใบสั่งซื้อ, รหัสลูกค้า, ขื่อลูกค้า, Item No.">
                            </div>
                            <div class="col-md-2">
                                {{-- ค้นหา Sale: รหัส (morder.supno) หรือชื่อพนักงานขาย — 04/12/2569 --}}
                                <input id="searchSale" data-fl-label="Sale" type="text" class="form-control"
                                    list="saleOptions" autocomplete="off" placeholder="รหัส / ชื่อ Sale">
                                <datalist id="saleOptions">
                                    @foreach($sale_options as $s)
                                        <option value="{{ $s['code'] }}">{{ $s['name'] }}</option>
                                    @endforeach
                                </datalist>
                            </div>
                            <div class="col-md-2">
                                <select id="searchCompany" class="form-select" data-fl-label="แผนก">
                                    <option value="">ทุกแผนก</option>
                                    @foreach($departments as $department)
                                        <option value="{{ $department->name }}">{{ $department->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                {{-- กรองสถานะแผนการผลิต (has_plan) — 26/10/2569 แทน dropdown mockup เดิม --}}
                                <select id="searchPlanStatus" class="form-select" data-fl-label="แผนการผลิต">
                                    <option value="">ทุกสถานะ</option>
                                    <option value="created">สร้างแล้ว</option>
                                    <option value="not_created">ยังไม่สร้าง</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                {{-- กรองวันที่สั่ง (morder.Mdate) ทั้งวัน — 26/10/2569 · flatpickr แสดง d/m/Y ค่าจริงเป็น Y-m-d --}}
                                <input type="text" id="searchMdate" data-fl-label="วันที่สั่ง"
                                    class="form-control flatpickr-date" autocomplete="off" placeholder="วว/ดด/ปปปป">
                            </div>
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
                                        <th class="col-2">Manage</th>
                                        <th class="col-1">Orderno</th>
                                        <th class="col-2">Mdate</th>
                                        <th class="col-1">Company</th>
                                        <th class="col-1">Custno</th>
                                        <th class="col-2">Custname</th>
                                        <th class="col-2">Item No</th>
                                        <th class="col-1">Stock</th>
                                        <th class="col-1">Production</th>
                                        <th class="col-2">แผนการผลิต</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>


    <!-- Sale Order Modal -->
    <div class="modal fade" id="saleorderModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" style="padding: 1.25rem 1.5rem 1.25rem; color: white; background-color: #54BAB9; position: relative;">
                        ใบสั่งซื้อ
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body" id="result_detail">

                </div>

            </div>
        </div>
    </div>
    <!-- Sale Order Modal -->

@endsection

@section('script')
@include('production-planning.partials.filter-toggle-js')
<script>

    var oTable;
    $(document).ready(function () {
        // flatpickr: บังคับช่องวันที่แสดง d/m/Y เหมือนกันทุกเครื่อง (ค่าจริงเป็น Y-m-d)
        $('.flatpickr-date').each(function () {
            if (!this._flatpickr) flatpickr(this, {
                dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true
            });
        });

        oTable = $('#dataTable').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            lengthChange: false,
            responsive: true,
            ajax: {
                url: "{{ route('production.order.datatable') }}",
                data: function(d) {
                    d.search = $('#searchInput').val();
                    d.company = $('#searchCompany').val();
                    d.sale = $('#searchSale').val();
                    d.plan_status = $('#searchPlanStatus').val();
                    d.mdate = $('#searchMdate').val();
                },
                error: function(xhr, error, thrown) {
                    console.error('AJAX Error:', error, thrown);
                }
            },
            // เปิดให้คลิกหัวคอลัมน์เพื่อ sort ได้ (Yajra จะ ORDER BY ตาม name ของคอลัมน์ให้อัตโนมัติ)
            columns: [
                // ปุ่มจัดการอยู่ซ้ายสุด (03/12/2569 ตามที่ผู้ใช้สั่ง) — <th> ต้องเรียงตรงกัน
                { 'className': "text-center", data: 'btnedit', name: 'btnedit', orderable: false, searchable: false },
                // คอลัมน์ลำดับ (#, DT_RowIndex) เอาออกแล้ว (03/12/2569 ตามที่ผู้ใช้สั่ง)
                { 'className': "text-center", data: 'Orderno', name: 'Orderno', orderable: true },
                { 'className': "text-center", data: 'Mdate', name: 'Mdate', orderable: true },
                { 'className': "text-center", data: 'Company', name: 'Company', orderable: true },
                { 'className': "text-left", data: 'Custno', name: 'Custno', orderable: true },
                { 'className': "text-left", data: 'Custname', name: 'Custname', orderable: true },
                // Item No รวมจาก suborder (แสดงจาก PHP) — sort ตาม alias itemno_sort (GROUP_CONCAT ใน SQL, 26/10/2569)
                { 'className': "text-left", data: 'itemno_list', name: 'itemno_sort', orderable: true, searchable: false },
                // น้ำหนักรวม S / P ของ suborder ทั้งออเดอร์ — sort ตาม alias จาก subquery SUM
                { 'className': "text-end", data: 'stock_total', name: 'stock_total', orderable: true, searchable: false },
                { 'className': "text-end", data: 'production_total', name: 'production_total', orderable: true, searchable: false },
                // sort สถานะแผนตาม alias has_plan (EXISTS ว่ามีการสร้างแผน ORDER แล้วหรือยัง)
                { 'className': "text-center", data: 'plan_badge', name: 'has_plan', orderable: true, searchable: false },
            ],
            // เริ่มต้นเรียงตามวันที่ (Mdate) จากใหม่ไปเก่า เหมือนลำดับเดิมที่เคย hard-code ใน controller
            order: [
                [2, 'desc'] // Mdate (Manage ซ้ายสุด + ไม่มีคอลัมน์ #)
            ],
            rowCallback: function(row, data, index) {

            },
            initComplete: function(settings, json) {
                console.log('DataTable loaded');
            }
        });
    });

    // แถบตัวกรองแบบพับได้ — ปุ่มล้างตัวกรองล้างทุกช่องแล้ว draw ครั้งเดียว (07/11/2569)
    $(function () {
        plInitFilterToggle({
            box: '#plFilterBox',
            table: '#dataTable',
            reset: function () {
                $('#searchInput').val('');
                $('#searchCompany').val('');
                $('#searchSale').val('');
                $('#searchPlanStatus').val('');
                var mdate = document.getElementById('searchMdate');
                if (mdate && mdate._flatpickr) mdate._flatpickr.clear(false); else $('#searchMdate').val('');
                oTable.draw();
            }
        });
    });

    // ช่อง Sale: พิมพ์แล้วหน่วง 400ms ก่อนค้นหา (เลือกจาก datalist ก็ยิง input เหมือนกัน)
    var saleTimer = null;
    $(document).on('input', '#searchSale', function(){
        clearTimeout(saleTimer);
        saleTimer = setTimeout(function(){ oTable.draw(); }, 400);
    });

    $(document).on('keyup', '#searchInput', function(e){
        e.preventDefault();
        oTable.draw();
    });

    $(document).on('change', '#searchCompany, #searchPlanStatus, #searchMdate', function(e){
        e.preventDefault();
        oTable.draw();
    });

    $(document).on('click', '.btn_view', function(e){
        e.preventDefault();
        let Orderno = $(this).data('orderno');
        $.ajax({
            type: 'GET',
            url: '{{ route("production.order.detail") }}',
            dataType: 'json',
            cache: false,
            data: {
                orderno: Orderno
            },
            success: function(response) {
                if (response.status == 200) {
                    $('#result_detail').html(response.data);
                    const modal = new bootstrap.Modal(document.getElementById('saleorderModal'));
                    modal.show();
                }
            },
            error: function(response) {
                console.log("error");
                console.log(response.responseJSON);
            }
        });
    })

    $(document).on('click', '.btn_edit', function(e){
        e.preventDefault();
        let Orderno = $(this).data('orderno');
        $.ajax({
            type: 'GET',
            url: '{{ route("production.order.convertplanning") }}',
            dataType: 'json',
            cache: false,
            data: {
                orderno: Orderno
            },
            success: function(response) {
                if (response.status == 200) {

                    // draw(false) = วาดตารางใหม่แต่คงหน้า pagination เดิมไว้ (ไม่เด้งกลับหน้า 1)
                    oTable.draw(false);

                    Swal.fire({
                        title: "Create Complate.!",
                        text: "successfuly create complate",
                        icon: "success",
                        showConfirmButton: false,
                        timer: 1500
                    });

                }else{
                    Swal.fire({
                        title: "Can not save!",
                        text: response.message,
                        icon: "error",
                        showConfirmButton: false,
                        timer: 1500
                    });
                }
            },
            error: function(response) {
                console.log("error");
                console.log(response.responseJSON);
            }
        });


    });


</script>

 <style>
    .modalHeadDecor .modal-header {
        padding: 0;
    }

    .modalHeadDecor .modal-title {
        padding: 1.25rem 1.5rem 1.25rem;
        color: white;
        background-color: #54BAB9;
        position: relative;
    }

    .modalHeadDecor .modal-title::after {
        position: absolute;
        top: 0;
        right: -65px;
        content: '';
        width: 0;
        height: 0;
        border-top: 65px solid #54BAB9;
        border-right: 65px solid transparent;
    }
</style>

@endsection
