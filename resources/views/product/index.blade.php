@extends('./layout/main')


@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-box text-primary"></i>
                                ข้อมูลสินค้า
                            </h3>
                            <p class="text-muted mb-0">
                                รายการข้อมูลสินค้า
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Table -->
            <div class="col-12 mt-4">
                <div class="card">

                    <div class="card-header">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-4">
                                <input id="searchInput" type="text" class="form-control"
                                placeholder="ค้นหา รหัสสินค้า / เรซิน / code / pack / batch / sampling ...">
                            </div>
                            <div class="col-md-3 ms-auto text-end">
                                <button type="button" class="btn btn-primary" id="btn_add"
                                    data-bs-target="#productModal">
                                    <i class="ti ti-plus me-1"></i> เพิ่มข้อมูล
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-header">
                        <div class="table-responsive">
                            <table id="dataTable" class="table table-striped table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th class="col-1">จัดการ</th>
                                        <th>รหัสสินค้า</th>
                                        <th>เรซิน</th>
                                        <th>Temp</th>
                                        <th>Code</th>
                                        <th>Packaging</th>
                                        <th>Batch</th>
                                        <th>Sampling</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <!-- Create/Edit Product Modal -->
    <div class="modal fade modalHeadDecor" id="productModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-box me-1"></i>ข้อมูลสินค้า
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="result_detail">
                    {{-- โหลดฟอร์มผ่าน AJAX --}}
                </div>
            </div>
        </div>
    </div>

    <!-- Modal เพิ่ม Temperature ใหม่ (เปิดซ้อนจากฟอร์มข้อมูลสินค้า) — ใช้ฟอร์ม/endpoint เดียวกับหน้าจัดการ Temperature -->
    {{-- data-bs-backdrop="false": กันชนกับ backdrop ของ modal ชั้นล่าง; z-index ยกให้อยู่บนสุดใน CSS --}}
    <div class="modal fade modalHeadDecor" id="productTempModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-list me-1"></i>เพิ่ม Temperature
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="product_temp_form_box">
                    {{-- โหลดฟอร์มผ่าน AJAX --}}
                </div>
            </div>
        </div>
    </div>
    {{-- modal ชั้นบนต้องอยู่เหนือ productModal (Bootstrap ตั้งทุกตัวเท่ากัน) --}}
    <style>#productTempModal { z-index: 1090; }</style>

@endsection

@section('script')
<script>

    var oTable;
    $(document).ready(function () {
        oTable = $('#dataTable').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            lengthChange: false,
            responsive: true,
            ajax: {
                url: "{{ route('product.datatable') }}",
                data: function(d) {
                    d.search = $('#searchInput').val();
                },
                error: function(xhr, error, thrown) {
                    console.error('AJAX Error:', error, thrown);
                }
            },
            columns: [
                // จัดการอยู่ซ้ายสุด + เอาคอลัมน์ลำดับ (#) ออก (03/12/2569 ตามที่ผู้ใช้สั่ง) — <th> ต้องเรียงตรงกัน
                { 'className': "text-center", data: 'btnaction', name: 'btnaction', orderable: false, searchable: false },
                { 'className': "text-left", data: 'product_code', name: 'product_code', orderable: false },
                { 'className': "text-left", data: 'resin', name: 'resin', orderable: false },
                { 'className': "text-left", data: 'temp_name', name: 'temp_name', orderable: false },
                { 'className': "text-left", data: 'code', name: 'code', orderable: false },
                { 'className': "text-left", data: 'pack', name: 'pack', orderable: false },
                { 'className': "text-left", data: 'batch', name: 'batch', orderable: false },
                { 'className': "text-left", data: 'sampling', name: 'sampling', orderable: false },
            ],
            // ไม่ส่ง order — controller เรียง id ล่าสุดเอง (เดิม [0,'asc'] ชี้คอลัมน์ # ที่ sort ไม่ได้อยู่แล้ว)
            order: [],
        });
    });

    $(document).on('keyup', '#searchInput', function(e){
        e.preventDefault();
        oTable.draw();
    });

    $(document).on('click', '#btn_add', function(e){
        e.preventDefault();
        $.ajax({
            url: "{{ route('product.edit') }}",
            method: "GET",
            data: { id: null },
            success: function(response) {
                $('#result_detail').html(response.data);
                enhanceSelects('#result_detail');   // ฟอร์มเพิ่งเข้า DOM → ยกระดับ select (Temp มี ~180 รายการ จึงกลายเป็นช่องค้นหาได้)
                $('#productModal').modal('show');
            }
        });
    });

    $(document).on('click', '.btn_edit', function(e){
        e.preventDefault();
        var id = $(this).data('id');
        $.ajax({
            url: "{{ route('product.edit') }}",
            method: "GET",
            data: { id: id },
            success: function(response) {
                $('#result_detail').html(response.data);
                enhanceSelects('#result_detail');   // ฟอร์มเพิ่งเข้า DOM → ยกระดับ select (Temp มี ~180 รายการ จึงกลายเป็นช่องค้นหาได้)
                $('#productModal').modal('show');
            }
        });
    });

    // ลบรายการ
    $(document).on('click', '.btn_delete', function(e){
        e.preventDefault();
        var id = $(this).data('id');
        Swal.fire({
            title: 'ยืนยันการลบ',
            text: 'ต้องการลบรายการนี้หรือไม่?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'ลบ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#d33',
        }).then(function(result){
            if (!result.isConfirmed) return;
            $.ajax({
                url: "{{ route('product.delete') }}",
                method: "POST",
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", id: id },
                success: function(res){
                    if (res.status == 200) {
                        oTable.draw(false); // draw(false) = คงหน้า pagination เดิม (ไม่เด้งกลับหน้า 1)
                        Swal.fire({ icon: 'success', title: res.message, toast: true,
                            position: 'top-end', timer: 1500, showConfirmButton: false });
                    } else {
                        Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: res.message || '' });
                    }
                },
                error: function(xhr){
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด',
                        text: xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
                }
            });
        });
    });

    // บันทึก — ฟอร์มถูกโหลดผ่าน AJAX จึงผูก delegation ที่ปุ่มบันทึก
    $(document).on('click', '#btn_product_save', function(e) {
        e.preventDefault();
        var $btn = $(this);

        // ตรวจฝั่ง client ก่อนยิง (UX) — server ยังเป็นด่านตัดสินจริง (รวมเช็คซ้ำที่ client ทำไม่ได้)
        var code = $('#product_code').val() || '';
        if (code === '') {
            Swal.fire({ icon: 'warning', title: 'ข้อมูลไม่ถูกต้อง', text: 'กรุณากรอกรหัสสินค้า' });
            return;
        }
        if (/\s/.test(code)) {
            Swal.fire({ icon: 'warning', title: 'ข้อมูลไม่ถูกต้อง', text: 'รหัสสินค้าต้องไม่มีช่องว่าง' });
            return;
        }

        var formData = $('#product_master_form').serialize();

        $btn.prop('disabled', true);
        $.ajax({
            url: "{{ route('product.store') }}",
            method: "POST",
            dataType: 'json',
            data: formData,
            success: function(response) {
                if (response.status == 200) {
                    $('#productModal').modal('hide');
                    oTable.draw(false); // draw(false) = คงหน้า pagination เดิม (ไม่เด้งกลับหน้า 1)
                    Swal.fire({
                        icon: 'success',
                        title: 'สำเร็จ',
                        text: response.message,
                        timer: 1800,
                        showConfirmButton: false
                    });
                } else {
                    Swal.fire({
                        icon: response.status == 422 ? 'warning' : 'error',
                        title: response.status == 422 ? 'ข้อมูลไม่ถูกต้อง' : 'เกิดข้อผิดพลาด',
                        text: response.message || ''
                    });
                }
            },
            error: function(xhr) {
                var msg = xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่';
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: msg });
            },
            complete: function() { $btn.prop('disabled', false); }
        });
    });

    // ---- เพิ่ม Temperature ใหม่จากฟอร์มข้อมูลสินค้า (modal ซ้อน) ----
    // ใช้ฟอร์ม/endpoint เดียวกับหน้า "จัดการ Temperature" (temp.edit / temp.store) จะได้ไม่ตกหล่นฟิลด์
    var productTempModal = new bootstrap.Modal(document.getElementById('productTempModal'));

    // กดปุ่ม + ข้างช่อง Temp → โหลดฟอร์ม Temp เปล่าเข้า modal ซ้อนแล้วเปิด
    $(document).on('click', '#btn_add_temp_inline', function (e) {
        e.preventDefault();
        $.ajax({
            url: "{{ route('temp.edit') }}",
            method: "GET",
            data: { id: null },
            success: function (res) {
                $('#product_temp_form_box').html(res.data);
                productTempModal.show();
            },
            error: function () {
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: 'โหลดฟอร์ม Temperature ไม่สำเร็จ' });
            }
        });
    });

    // บันทึก Temp ใหม่ → success แล้ว append option + เลือกตัวใหม่ใน dropdown Temp ทันที
    // scope selector ไว้ใน modal ซ้อน กันชนกับปุ่มบันทึกอื่น
    $(document).on('click', '#productTempModal #btn_temp_save', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var formData = $('#productTempModal #temp_master_form').serialize();

        $btn.prop('disabled', true);
        $.ajax({
            url: "{{ route('temp.store') }}",
            method: "POST",
            dataType: 'json',
            data: formData,
            success: function (res) {
                if (res.status == 200) {
                    var t = res.data || {};
                    var $sel = $('#product_temp_id');
                    if (t.id && $sel.length) {
                        // กันซ้ำ: เพิ่ม option เฉพาะเมื่อยังไม่มีในลิสต์ แล้วเลือกตัวใหม่
                        if ($sel.find('option[value="' + t.id + '"]').length === 0) {
                            $sel.append($('<option>', { value: t.id, text: t.Temp1 }));
                        }
                        $sel.val(String(t.id));
                        // select ถูกยกระดับด้วย enhanceSelects (select2) → ยกระดับซ้ำให้เห็น option/ค่าที่เพิ่งเปลี่ยน
                        enhanceSelects($sel);
                    }
                    productTempModal.hide();
                    Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message,
                        timer: 1600, showConfirmButton: false });
                } else {
                    Swal.fire({
                        icon: res.status == 422 ? 'warning' : 'error',
                        title: res.status == 422 ? 'ข้อมูลไม่ถูกต้อง' : 'เกิดข้อผิดพลาด',
                        text: res.message || ''
                    });
                }
            },
            error: function (xhr) {
                var msg = xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่';
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: msg });
            },
            complete: function () { $btn.prop('disabled', false); }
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
