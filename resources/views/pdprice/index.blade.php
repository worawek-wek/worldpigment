@extends('./layout/main')

{{-- ราคาทุน (pdprice) — เมนู Settings 15/12/2569 · โครงเดียวกับ color-rate/index --}}

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-coin text-primary"></i>
                                ราคาทุน
                            </h3>
                            <p class="text-muted mb-0">
                                ราคาทุนต่อรหัสสินค้า (pdprice) · ทั้งหมด {{ number_format($total) }} รหัส
                            </p>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            {{-- ประวัติทุกรหัส (รวมที่ถูกลบไปแล้ว) 15/12/2569 --}}
                            <button type="button" class="btn btn-info waves-effect" id="btn_history_all">
                                <i class="ti ti-history me-1"></i> ประวัติการแก้ไขราคาทุน
                            </button>
                            {{-- นำเข้าไฟล์ราคาทุน: สรุปก่อน → ยืนยัน 15/12/2569 --}}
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
                <div class="alert alert-info mb-0 py-2">
                    <i class="ti ti-info-circle me-1"></i>
                    ราคาขาย 1 = ราคาทุน × คูณ ÷ หาร + บวก ตามเงื่อนไขที่เมนู <strong>"ตั้งค่าเงื่อนไขราคา"</strong>
                    · ราคาขาย 2 / 3 คิดต่อจากราคาขาย 1
                </div>
            </div>

            <div class="col-12 mt-4">
                <div class="card">

                    <div class="card-header">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-4">
                                <input id="searchInput" type="text" class="form-control"
                                    placeholder="ค้นหารหัสสินค้า...">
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
                                        <th class="col-2">จัดการ</th>
                                        <th class="col-3">รหัสสินค้า</th>
                                        <th class="col-3">ราคาทุน</th>
                                        <th class="col-4">ราคาขาย 1 / 2 / 3</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <div class="modal fade modalHeadDecor" id="pdPriceModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-coin me-1"></i>ราคาทุน
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="result_detail"></div>
            </div>
        </div>
    </div>

    <!-- Import Modal (15/12/2569) — 1. เลือกไฟล์ → 2. ดูสรุป → 3. ยืนยัน -->
    <div class="modal fade modalHeadDecor" id="pdPriceImportModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-file-import me-1"></i>นำเข้าไฟล์ราคาทุน
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="import_step_file">
                        <label class="form-label" for="import_file">เลือกไฟล์</label>
                        <input type="file" class="form-control" id="import_file" accept=".sql,.csv,.txt">
                        <div class="form-text">
                            รองรับ <strong>.sql</strong> (ไฟล์ dump จากโปรแกรมเดิม — <code>INSERT INTO pdprice VALUES ('รหัส','ราคา')</code>)
                            หรือ <strong>.csv / .txt</strong> (2 คอลัมน์: รหัสสินค้า, ราคาทุน) · ขนาดไม่เกิน 7 MB
                        </div>
                        <div class="alert alert-info py-2 small mt-3 mb-0">
                            <i class="ti ti-info-circle me-1"></i>
                            ระบบจะ <strong>เพิ่มรหัสใหม่</strong> และ <strong>แก้ราคาที่ต่าง</strong> เท่านั้น ·
                            ไม่ลบรหัสที่ไม่มีในไฟล์ · ไม่ลบ/สร้างตารางใหม่ · ทุกการเปลี่ยนแปลงบันทึกในประวัติ ·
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

    <!-- History Modal (15/12/2569) — ปุ่มในแถว = แถวเดียว · ปุ่มบนหัวหน้า = ทุกรหัส -->
    <div class="modal fade modalHeadDecor" id="pdPriceHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-history me-1"></i>ประวัติการแก้ไขราคาทุน
                        <span id="history_title_code"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3" id="history_search_box">
                        <div class="col-md-4">
                            <input id="historySearch" type="text" class="form-control" placeholder="ค้นหารหัสสินค้า...">
                        </div>
                    </div>
                    <div id="history_result"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('script')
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
                url: "{{ route('pdprice.datatable') }}",
                data: function(d) {
                    d.search = $('#searchInput').val();
                },
                error: function(xhr, error, thrown) {
                    console.error('AJAX Error:', error, thrown);
                }
            },
            columns: [
                { className: 'text-center', data: 'btnaction', name: 'btnaction', orderable: false, searchable: false },
                { className: 'text-left',   data: 'PdCode',    name: 'PdCode',    orderable: true },
                { className: 'text-end',    data: 'Price',     name: 'Price',     orderable: true, searchable: false },
                // คำนวณใน PHP ต่อแถว จึง sort ไม่ได้
                { className: 'text-end',    data: 'sell',      name: 'sell',      orderable: false, searchable: false },
            ],
            order: [],
        });
    });

    // ตาราง 5 หมื่นแถว — หน่วงก่อนค้น
    $(document).on('keyup', '#searchInput', function(){
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function(){ oTable.draw(); }, 400);
    });

    $(document).on('click', '#btn_clear_filter', function(e){
        e.preventDefault();
        $('#searchInput').val('');
        oTable.draw();
    });

    function openPdPriceForm(id){
        $.ajax({
            url: "{{ route('pdprice.edit') }}",
            method: "GET",
            data: { id: id },
            success: function(response) {
                $('#result_detail').html(response.data);
                $('#pdPriceModal').modal('show');
            },
            error: function(){
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: 'โหลดฟอร์มไม่สำเร็จ' });
            }
        });
    }

    $(document).on('click', '#btn_add', function(e){
        e.preventDefault();
        openPdPriceForm(null);
    });

    $(document).on('click', '.btn_edit', function(e){
        e.preventDefault();
        openPdPriceForm($(this).data('id'));
    });

    // ─── นำเข้าไฟล์ (15/12/2569) ───
    // ส่งเนื้อไฟล์เป็น "ข้อความ" ไม่ใช่ file upload — php ตั้ง upload_max_filesize 2M
    // แต่ไฟล์ลูกค้า ~2.6MB · post_max_size 8M ⇒ จำกัดที่ 7MB
    var IMPORT_MAX_BYTES = 7 * 1024 * 1024;
    var importToken = null, importChanges = 0;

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
        $('#pdPriceImportModal').modal('show');
    });

    $(document).on('click', '#btn_import_back', function(e){
        e.preventDefault();
        importReset();
    });

    $(document).on('click', '#btn_import_preview', function(e){
        e.preventDefault();
        var file = $('#import_file')[0].files[0];
        if (!file) {
            Swal.fire({ icon: 'warning', title: 'กรุณาเลือกไฟล์', target: '#pdPriceImportModal' });
            return;
        }
        if (file.size > IMPORT_MAX_BYTES) {
            Swal.fire({ icon: 'warning', title: 'ไฟล์ใหญ่เกิน 7 MB', target: '#pdPriceImportModal' });
            return;
        }
        var $btn = $(this).prop('disabled', true);
        var reader = new FileReader();
        reader.onload = function(){
            $('#import_step_summary').removeClass('d-none');
            showTableLoading('#import_step_summary');
            $.ajax({
                url: "{{ route('pdprice.import.preview') }}",
                method: 'POST',
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", file_name: file.name, content: reader.result },
                success: function(res){
                    if (res.status != 200) {
                        $('#import_step_summary').addClass('d-none').empty();
                        Swal.fire({ icon: 'warning', title: 'นำเข้าไม่ได้', text: res.message || '', target: '#pdPriceImportModal' });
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
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: msg, target: '#pdPriceImportModal' });
                    $btn.prop('disabled', false);
                }
            });
        };
        reader.onerror = function(){
            Swal.fire({ icon: 'error', title: 'อ่านไฟล์ไม่ได้', target: '#pdPriceImportModal' });
            $btn.prop('disabled', false);
        };
        reader.readAsText(file);
    });

    $(document).on('click', '#btn_import_confirm', function(e){
        e.preventDefault();
        if (!importToken) return;
        var $btn = $(this);
        Swal.fire({
            title: 'ยืนยันนำเข้า',
            html: 'จะเปลี่ยนราคาทุน <strong>' + importChanges.toLocaleString() + '</strong> รหัส<br>'
                + '<span class="small text-danger">ราคาขาย 1/2/3 และด่านราคาของรหัสเหล่านี้จะเปลี่ยนทันที</span>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'ยืนยันนำเข้า',
            cancelButtonText: 'ยกเลิก',
            target: '#pdPriceImportModal',
        }).then(function(result){
            if (!result.isConfirmed) return;
            $btn.prop('disabled', true);
            $.ajax({
                url: "{{ route('pdprice.import.confirm') }}",
                method: 'POST',
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", token: importToken },
                success: function(res){
                    if (res.status == 200) {
                        $('#pdPriceImportModal').modal('hide');
                        oTable.draw(false);
                        Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
                    } else {
                        Swal.fire({ icon: 'warning', title: 'นำเข้าไม่ได้', text: res.message || '', target: '#pdPriceImportModal' });
                    }
                },
                error: function(xhr){
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: xhr.responseJSON?.message || 'นำเข้าไม่สำเร็จ — ไม่มีข้อมูลถูกเปลี่ยน', target: '#pdPriceImportModal' });
                },
                complete: function(){ $btn.prop('disabled', false); }
            });
        });
    });

    // ─── ประวัติการแก้ไข (15/12/2569) ───
    // historyId = แถวที่ดูอยู่ (0 = ทุกรหัส)
    var historyId = 0, historyXhr = null, historyTimer = null;

    function loadPdPriceHistory(){
        if (historyXhr) historyXhr.abort();
        showTableLoading('#history_result');
        historyXhr = $.ajax({
            url: "{{ route('pdprice.history') }}",
            method: "GET",
            data: { id: historyId, search: $('#historySearch').val() },
            success: function(res){
                $('#history_result').html(res.data);
            },
            error: function(xhr, textStatus){
                if (textStatus === 'abort') return;
                showTableError('#history_result');
            }
        });
    }

    function openPdPriceHistory(id, code){
        historyId = id || 0;
        $('#historySearch').val('');
        $('#history_title_code').text(historyId ? '— ' + code : '');
        // ช่องค้นหาใช้เฉพาะตอนดูทุกรหัส
        $('#history_search_box').toggleClass('d-none', historyId !== 0);
        $('#pdPriceHistoryModal').modal('show');
        loadPdPriceHistory();
    }

    $(document).on('click', '#btn_history_all', function(e){
        e.preventDefault();
        openPdPriceHistory(0, '');
    });

    $(document).on('click', '.btn_history', function(e){
        e.preventDefault();
        openPdPriceHistory(Number($(this).data('id')), String($(this).data('code')));
    });

    $(document).on('keyup', '#historySearch', function(){
        clearTimeout(historyTimer);
        historyTimer = setTimeout(loadPdPriceHistory, 400);
    });

    $(document).on('click', '.btn_delete', function(e){
        e.preventDefault();
        var id = $(this).data('id');
        var code = $('<div>').text(String($(this).data('code'))).html();
        Swal.fire({
            title: 'ยืนยันการลบ',
            html: 'ต้องการลบราคาทุนของรหัส <strong>' + code + '</strong> หรือไม่?'
                + '<div class="small text-danger mt-2">ลบแล้วระบบจะคิดราคาขายของรหัสนี้ไม่ได้</div>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'ลบ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#d33',
        }).then(function(result){
            if (!result.isConfirmed) return;
            $.ajax({
                url: "{{ route('pdprice.delete') }}",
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

    $(document).on('click', '#btn_pdprice_save', function(e) {
        e.preventDefault();
        var $btn = $(this);

        // ช่องราคาใช้ js-comma → ถอดคอมมาก่อน serialize
        stripCommaFields('#pdprice_form');
        var formData = $('#pdprice_form').serialize();

        $btn.prop('disabled', true);
        $.ajax({
            url: "{{ route('pdprice.store') }}",
            method: "POST",
            dataType: 'json',
            data: formData,
            success: function(response) {
                if (response.status == 200) {
                    $('#pdPriceModal').modal('hide');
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
