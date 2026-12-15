@extends('./layout/main')

{{-- TestMai (access_testmai — ใบเทส) — เมนู Settings 15/12/2569 · โครงเดียวกับ pdprice/index --}}

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-flask text-primary"></i>
                                TestMai
                            </h3>
                            <p class="text-muted mb-0">
                                ใบเทส (access_testmai) · ทั้งหมด {{ number_format($total) }} ใบ
                            </p>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            {{-- ประวัติทุกใบ (รวมที่ถูกลบไปแล้ว) 15/12/2569 --}}
                            <button type="button" class="btn btn-info waves-effect" id="btn_history_all">
                                <i class="ti ti-history me-1"></i> ประวัติการแก้ไข
                            </button>
                            {{-- นำเข้าไฟล์ .sql จากโปรแกรมเดิม: สรุปก่อน → ยืนยัน 15/12/2569 --}}
                            <button type="button" class="btn btn-success" id="btn_import">
                                <i class="ti ti-file-import me-1"></i> นำเข้าไฟล์
                            </button>
                            <button type="button" class="btn btn-primary" id="btn_add">
                                <i class="ti ti-plus me-1"></i> เพิ่มข้อมูล
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 mt-4">
                <div class="card">

                    <div class="card-header">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-4">
                                <input id="searchInput" type="text" class="form-control"
                                    placeholder="ค้นหา Test No. / Lot / Sample / ลูกค้า / Resin / ผู้เทียบสี...">
                            </div>
                            <div class="col-md-auto">
                                <button type="button" class="btn btn-label-secondary waves-effect" id="btn_clear_filter">
                                    <i class="ti ti-filter-off me-1"></i> ล้างตัวกรอง
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-header">
                        <div class="table-responsive">
                            <table id="dataTable" class="table table-striped wp-zebra table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>จัดการ</th>
                                        <th>Test No.</th>
                                        <th>วันที่</th>
                                        <th>Lot Test</th>
                                        <th>รหัสลูกค้า</th>
                                        <th>ชื่อลูกค้า</th>
                                        <th>Sample</th>
                                        <th>SPdCode</th>
                                        <th>TNet</th>
                                        <th>อนุมัติ</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <div class="modal fade modalHeadDecor" id="testMaiModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-flask me-1"></i>TestMai
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="result_detail"></div>
            </div>
        </div>
    </div>

    <!-- Import Modal (15/12/2569) — 1. เลือกไฟล์ → 2. ดูสรุป → 3. ยืนยัน -->
    <div class="modal fade modalHeadDecor" id="testMaiImportModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-file-import me-1"></i>นำเข้าไฟล์ TestMai
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="import_step_file">
                        <label class="form-label" for="import_file">เลือกไฟล์</label>
                        <input type="file" class="form-control" id="import_file" accept=".sql,.txt">
                        <div class="form-text">
                            ไฟล์ <strong>.sql</strong> ที่ export จากโปรแกรมเดิม (<code>INSERT INTO testmai VALUES (...)</code>) ·
                            รองรับภาษาไทยแบบ TIS-620 และ UTF-8 · ขนาดไม่เกิน 7 MB
                        </div>
                        <div class="alert alert-info py-2 small mt-3 mb-0">
                            <i class="ti ti-info-circle me-1"></i>
                            ระบบเทียบด้วย <strong>Test No.</strong> — <strong>เพิ่มใบใหม่</strong> และ <strong>แก้ช่องที่ข้อมูลต่าง</strong> เท่านั้น ·
                            ไม่ลบใบที่ไม่มีในไฟล์ · ไม่ลบ/สร้างตารางใหม่ ·
                            กด "ตรวจสอบไฟล์" แล้วจะเห็นสรุปก่อน ยังไม่บันทึกจนกว่าจะกดยืนยัน
                        </div>
                    </div>
                    <div id="import_step_summary" class="d-none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="button" class="btn btn-label-primary d-none" id="btn_import_back">
                        <i class="ti ti-arrow-left me-1"></i> เลือกไฟล์ใหม่
                    </button>
                    <button type="button" class="btn btn-primary" id="btn_import_preview">
                        <i class="ti ti-search me-1"></i> ตรวจสอบไฟล์
                    </button>
                    <button type="button" class="btn btn-success d-none" id="btn_import_confirm">
                        <i class="ti ti-check me-1"></i> ยืนยันนำเข้า
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- History Modal (15/12/2569) — ปุ่มในแถว = ใบเดียว · ปุ่มบนหัวหน้า = ทุกใบ -->
    <div class="modal fade modalHeadDecor" id="testMaiHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-history me-1"></i>ประวัติการแก้ไข TestMai
                        <span id="history_title_code"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3" id="history_search_box">
                        <div class="col-md-4">
                            <input id="historySearch" type="text" class="form-control" placeholder="ค้นหา Test No....">
                        </div>
                    </div>
                    <div id="history_result"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
<style>
    /* flatpickr.css ของ theme ตั้ง z-index 999 ต่ำกว่า modal */
    .flatpickr-calendar { z-index: 1092; }
</style>
<script>
    var oTable, searchTimer = null;

    $(document).ready(function () {
        oTable = $('#dataTable').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            lengthChange: false,
            responsive: true,
            ajax: {
                url: "{{ route('testmai.datatable') }}",
                data: function(d) {
                    d.search = $('#searchInput').val();
                },
                error: function(xhr, error, thrown) {
                    console.error('AJAX Error:', error, thrown);
                }
            },
            columns: [
                { className: 'text-center', data: 'btnaction', name: 'btnaction', orderable: false, searchable: false },
                { data: 'TestNo',  name: 'TestNo' },
                { data: 'Tdate',   name: 'Tdate',   searchable: false },
                { data: 'Lotno',   name: 'Lotno' },
                { data: 'CCode',   name: 'CCode' },
                { data: 'CName',   name: 'CName' },
                { data: 'TDecs',   name: 'TDecs' },
                { className: 'text-center', data: 'SPdCode', name: 'SPdCode' },
                { className: 'text-end',    data: 'TNet',    name: 'TNet', searchable: false },
                { className: 'text-center', data: 'App',     name: 'App',  searchable: false },
            ],
            order: [],
        });
    });

    $(document).on('keyup', '#searchInput', function(){
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function(){ oTable.draw(); }, 400);
    });

    $(document).on('click', '#btn_clear_filter', function(e){
        e.preventDefault();
        $('#searchInput').val('');
        oTable.draw();
    });

    function openTestMaiForm(id){
        $.ajax({
            url: "{{ route('testmai.edit') }}",
            method: "GET",
            data: { id: id },
            success: function(response) {
                $('#result_detail').html(response.data);
                // ฟอร์มโหลดผ่าน AJAX → ผูก flatpickr ใหม่ทุกครั้ง
                flatpickr('#testmai_form .tm-datepicker', {
                    dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true
                });
                $('#testMaiModal').modal('show');
            },
            error: function(){
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: 'โหลดฟอร์มไม่สำเร็จ' });
            }
        });
    }

    $(document).on('click', '#btn_add', function(e){
        e.preventDefault();
        openTestMaiForm(null);
    });

    $(document).on('click', '.btn_edit', function(e){
        e.preventDefault();
        openTestMaiForm($(this).data('id'));
    });

    // กด Enter ในช่องกรอกไม่ submit
    $(document).on('keydown', '#testmai_form input', function(e){
        if (e.key === 'Enter') e.preventDefault();
    });

    // ─── นำเข้าไฟล์ (15/12/2569) ───
    // ไฟล์โปรแกรมเดิมเป็น TIS-620 (CP874) → อ่านเป็น bytes แล้วถอดรหัสเอง:
    // UTF-8 ไม่ผ่าน = windows-874 · ส่งเป็นข้อความ (ไม่ใช่ file upload — upload_max_filesize ของ server 2M)
    var IMPORT_MAX_BYTES = 7 * 1024 * 1024;
    var importToken = null, importChanges = 0;

    function decodeImportBytes(buf){
        try {
            return new TextDecoder('utf-8', { fatal: true }).decode(buf);
        } catch (e) {
            return new TextDecoder('windows-874').decode(buf);
        }
    }

    function importReset(){
        importToken = null; importChanges = 0;
        $('#import_file').val('');
        $('#import_step_file').removeClass('d-none');
        $('#import_step_summary').addClass('d-none').empty();
        $('#btn_import_preview').removeClass('d-none').prop('disabled', false);
        $('#btn_import_back, #btn_import_confirm').addClass('d-none');
    }

    $(document).on('click', '#btn_import', function(e){
        e.preventDefault();
        importReset();
        $('#testMaiImportModal').modal('show');
    });

    $(document).on('click', '#btn_import_back', function(e){
        e.preventDefault();
        importReset();
    });

    $(document).on('click', '#btn_import_preview', function(e){
        e.preventDefault();
        var file = $('#import_file')[0].files[0];
        if (!file) {
            Swal.fire({ icon: 'warning', title: 'กรุณาเลือกไฟล์', target: '#testMaiImportModal' });
            return;
        }
        if (file.size > IMPORT_MAX_BYTES) {
            Swal.fire({ icon: 'warning', title: 'ไฟล์ใหญ่เกิน 7 MB', target: '#testMaiImportModal' });
            return;
        }
        var $btn = $(this).prop('disabled', true);
        var reader = new FileReader();
        reader.onload = function(){
            var content = decodeImportBytes(reader.result);
            $('#import_step_summary').removeClass('d-none');
            showTableLoading('#import_step_summary');
            $.ajax({
                url: "{{ route('testmai.import.preview') }}",
                method: 'POST',
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", file_name: file.name, content: content },
                success: function(res){
                    if (res.status != 200) {
                        $('#import_step_summary').addClass('d-none').empty();
                        Swal.fire({ icon: 'warning', title: 'นำเข้าไม่ได้', text: res.message || '', target: '#testMaiImportModal' });
                        $btn.prop('disabled', false);
                        return;
                    }
                    importToken = res.token;
                    importChanges = res.changes;
                    $('#import_step_file').addClass('d-none');
                    $('#import_step_summary').html(res.html);
                    $btn.addClass('d-none');
                    $('#btn_import_back').removeClass('d-none');
                    $('#btn_import_confirm').toggleClass('d-none', res.changes === 0);
                },
                error: function(xhr){
                    $('#import_step_summary').addClass('d-none').empty();
                    var msg = xhr.status === 413 ? 'ไฟล์ใหญ่เกินที่ server รับได้' : (xhr.responseJSON?.message || 'ตรวจสอบไฟล์ไม่สำเร็จ');
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: msg, target: '#testMaiImportModal' });
                    $btn.prop('disabled', false);
                }
            });
        };
        reader.onerror = function(){
            Swal.fire({ icon: 'error', title: 'อ่านไฟล์ไม่ได้', target: '#testMaiImportModal' });
            $btn.prop('disabled', false);
        };
        reader.readAsArrayBuffer(file);
    });

    $(document).on('click', '#btn_import_confirm', function(e){
        e.preventDefault();
        if (!importToken) return;
        var $btn = $(this);
        Swal.fire({
            title: 'ยืนยันนำเข้า',
            html: 'จะเพิ่ม/แก้ใบเทส <strong>' + importChanges.toLocaleString() + '</strong> ใบ'
                + '<div class="small text-danger mt-1">จอ Test Price จะใช้ข้อมูลใหม่ทันที</div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'ยืนยันนำเข้า',
            cancelButtonText: 'ยกเลิก',
            target: '#testMaiImportModal',
        }).then(function(result){
            if (!result.isConfirmed) return;
            $btn.prop('disabled', true);
            $.ajax({
                url: "{{ route('testmai.import.confirm') }}",
                method: 'POST',
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", token: importToken },
                success: function(res){
                    if (res.status == 200) {
                        $('#testMaiImportModal').modal('hide');
                        oTable.draw(false);
                        Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
                    } else {
                        Swal.fire({ icon: 'warning', title: 'นำเข้าไม่ได้', text: res.message || '', target: '#testMaiImportModal' });
                    }
                },
                error: function(xhr){
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: xhr.responseJSON?.message || 'นำเข้าไม่สำเร็จ — ไม่มีข้อมูลถูกเปลี่ยน', target: '#testMaiImportModal' });
                },
                complete: function(){ $btn.prop('disabled', false); }
            });
        });
    });

    // ─── ประวัติการแก้ไข (15/12/2569) — historyId = ใบที่ดูอยู่ (0 = ทุกใบ) ───
    var historyId = 0, historyXhr = null, historyTimer = null;

    function loadTestMaiHistory(){
        if (historyXhr) historyXhr.abort();
        showTableLoading('#history_result');
        historyXhr = $.ajax({
            url: "{{ route('testmai.history') }}",
            method: "GET",
            data: { id: historyId, search: $('#historySearch').val() },
            success: function(res){ $('#history_result').html(res.data); },
            error: function(xhr, textStatus){
                if (textStatus === 'abort') return;
                showTableError('#history_result');
            }
        });
    }

    function openTestMaiHistory(id, code){
        historyId = id || 0;
        $('#historySearch').val('');
        $('#history_title_code').text(historyId ? '— ' + code : '');
        $('#history_search_box').toggleClass('d-none', historyId !== 0);
        $('#testMaiHistoryModal').modal('show');
        loadTestMaiHistory();
    }

    $(document).on('click', '#btn_history_all', function(e){
        e.preventDefault();
        openTestMaiHistory(0, '');
    });

    $(document).on('click', '.btn_history', function(e){
        e.preventDefault();
        openTestMaiHistory(Number($(this).data('id')), String($(this).data('code')));
    });

    $(document).on('keyup', '#historySearch', function(){
        clearTimeout(historyTimer);
        historyTimer = setTimeout(loadTestMaiHistory, 400);
    });

    $(document).on('click', '.btn_delete', function(e){
        e.preventDefault();
        var id = $(this).data('id');
        var code = $('<div>').text(String($(this).data('code'))).html();
        Swal.fire({
            title: 'ยืนยันการลบ',
            html: 'ต้องการลบใบเทส <strong>' + code + '</strong> หรือไม่?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'ลบ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#d33',
        }).then(function(result){
            if (!result.isConfirmed) return;
            $.ajax({
                url: "{{ route('testmai.delete') }}",
                method: "POST",
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", id: id },
                success: function(res){
                    if (res.status == 200) {
                        oTable.draw(false);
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

    $(document).on('click', '#btn_testmai_save', function(e) {
        e.preventDefault();
        var $btn = $(this);

        // ช่องตัวเลขใช้ js-comma → ถอดคอมมาก่อน serialize
        stripCommaFields('#testmai_form');
        var formData = $('#testmai_form').serialize();

        $btn.prop('disabled', true);
        $.ajax({
            url: "{{ route('testmai.store') }}",
            method: "POST",
            dataType: 'json',
            data: formData,
            success: function(response) {
                if (response.status == 200) {
                    $('#testMaiModal').modal('hide');
                    oTable.draw(false);
                    Swal.fire({ icon: 'success', title: 'สำเร็จ', text: response.message,
                        timer: 1800, showConfirmButton: false });
                } else {
                    Swal.fire({
                        icon: response.status == 422 ? 'warning' : 'error',
                        title: response.status == 422 ? 'ข้อมูลไม่ถูกต้อง' : 'เกิดข้อผิดพลาด',
                        text: response.message || ''
                    });
                }
            },
            error: function(xhr) {
                Swal.fire({ icon: 'error', title: 'ผิดพลาด',
                    text: xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
            },
            complete: function() { $btn.prop('disabled', false); }
        });
    });
</script>
@endsection
