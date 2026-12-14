@extends('./layout/main')


@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-tools text-primary"></i>
                                จัดการเครื่องจักร
                            </h3>

                            <p class="text-muted mb-0">
                                ข้อมูลเครื่องจักรในแต่ละแผนก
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
                            <div class="col-md-3">
                                <input id="searchInput" type="text" class="form-control"
                                placeholder="ค้นหา...">
                            </div>
                            <div class="col-md-2">
                                <select id="searchDept" class="form-select">
                                    <option value="">ทุกแผนก</option>
                                    @foreach($dept_codes as $code)
                                        <option value="{{ $code }}">{{ $code }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select id="searchGroup" class="form-select">
                                    <option value="">ทุกกลุ่ม</option>
                                    @foreach($group_codes as $g)
                                        <option value="{{ $g }}">{{ $g }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 ms-auto text-end">
                                {{-- โผล่เมื่อคลิกเรียงคอลัมน์อื่นอยู่ — กดแล้วกลับไปเรียงตามลำดับที่ลากจัดไว้ (14/12/2569) --}}
                                <button type="button" class="btn btn-label-secondary d-none me-1" id="btn_sort_reset"
                                    title="กลับไปเรียงตามลำดับที่จัดไว้ (ลากจัดลำดับได้)">
                                    <i class="ti ti-arrows-sort me-1"></i> เรียงตามลำดับ
                                </button>
                                <button type="button" class="btn btn-primary" id="btn_add"
                                    data-bs-target="#machineModal">
                                    <i class="ti ti-plus me-1"></i> เพิ่มเครื่องจักร
                                </button>
                            </div>

                        </div>
                    </div>

                    <div class="card-header">
                        <div class="table-responsive">
                            <table id="dataTable" class="table table-striped table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th class="col-2">จัดการ</th>
                                        <th class="mc-col-drag">ลำดับ</th>
                                        <th class="col-2">แผนก</th>
                                        <th class="col-2">เครื่องจักร (MBX)</th>
                                        <th class="col-3">Speed RPM</th>
                                        <th class="col-2">ประเภท/กลุ่ม</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>

    <!-- Create/Edit Machine Modal -->
    <div class="modal fade modalHeadDecor" id="machineModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="ti ti-tools me-1"></i>เครื่องจักร
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="result_detail">
                    {{-- โหลดฟอร์มผ่าน AJAX --}}
                </div>
            </div>
        </div>
    </div>

@endsection

@section('script')
<script src="{{ asset('assets/vendor/libs/sortablejs/sortable.js') }}"></script>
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
                url: "{{ route('machine.datatable') }}",
                data: function(d) {
                    d.search = $('#searchInput').val();
                    d.dept   = $('#searchDept').val();
                    d.group  = $('#searchGroup').val();
                },
                error: function(xhr, error, thrown) {
                    console.error('AJAX Error:', error, thrown);
                }
            },
            // เปิดให้คลิกหัวคอลัมน์เพื่อ sort ได้ (Yajra จะ ORDER BY ตาม name ของคอลัมน์ให้อัตโนมัติ)
            columns: [
                // # เป็นเลขลำดับที่นับหลัง query จึง sort ไม่ได้ (จะ renumber ตามผลลัพธ์ที่เรียงแล้ว)
                // จัดการอยู่ซ้ายสุด + เอาคอลัมน์ลำดับ (#) ออก (03/12/2569 ตามที่ผู้ใช้สั่ง) — <th> ต้องเรียงตรงกัน
                // (แผนก/MBX ยังเป็น index 1/2 → order เดิมใช้ได้)
                { 'className': "text-center", data: 'btnedit', name: 'btnedit', orderable: false, searchable: false },
                // ที่จับลากจัดลำดับ (14/12/2569) — ไม่ให้คลิกเรียง (ใช้ปุ่ม "เรียงตามลำดับ" แทน)
                { 'className': "text-center", data: 'drag', name: 'sort', orderable: false, searchable: false },
                { 'className': "text-center", data: 'dept', name: 'dept', orderable: true },
                { 'className': "text-center", data: 'MBX', name: 'MBX', orderable: true },
                { 'className': "text-center", data: 'speed_rpm', name: 'speed_rpm', orderable: true, searchable: false },
                { 'className': "text-center", data: 'group', name: 'group', orderable: true, searchable: false },
            ],
            // เริ่มต้น = ลำดับที่ลากจัดไว้ (server เรียง sort → id เมื่อไม่มี order ส่งไป) — 14/12/2569
            // เดิมเรียงแผนก → MBX
            order: [],
            drawCallback: function() {
                initMachineSortable();
            },
        });
    });

    // ===== ลากจัดลำดับ (14/12/2569 ตามที่ผู้ใช้สั่ง) =====
    // ลากได้เฉพาะตอนเรียงตามลำดับที่จัดไว้ (ไม่ได้คลิกเรียงคอลัมน์อื่น) — ลากภายในหน้าที่แสดงอยู่
    var machineSortable = null;

    function machineSortedByColumn() {
        return oTable && oTable.order().length > 0;
    }

    function initMachineSortable() {
        if (machineSortable) {
            machineSortable.destroy();
            machineSortable = null;
        }

        var byColumn = machineSortedByColumn();
        $('#dataTable').toggleClass('mc-drag-off', byColumn);
        $('#btn_sort_reset').toggleClass('d-none', !byColumn);

        var tbody = document.querySelector('#dataTable tbody');
        if (byColumn || !tbody || typeof Sortable === 'undefined' || !$('#dataTable .mc-handle').length) {
            return;
        }

        machineSortable = Sortable.create(tbody, {
            handle: '.mc-handle',
            draggable: 'tr',
            animation: 150,
            ghostClass: 'mc-ghost',
            onEnd: function(evt) {
                if (evt.oldIndex === evt.newIndex) return;

                var ids = $('#dataTable tbody .mc-handle').map(function() {
                    return $(this).data('id');
                }).get();

                $.ajax({
                    url: "{{ route('machine.reorder') }}",
                    method: "POST",
                    dataType: 'json',
                    data: { _token: "{{ csrf_token() }}", ids: ids },
                    success: function() {
                        oTable.draw(false);
                    },
                    error: function(xhr) {
                        Swal.fire({ icon: 'error', title: 'บันทึกลำดับไม่สำเร็จ',
                            text: xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
                        oTable.draw(false); // โหลดลำดับจริงกลับมา
                    }
                });
            }
        });
    }

    $(document).on('click', '#btn_sort_reset', function(e){
        e.preventDefault();
        oTable.order([]).draw();
    });

    $(document).on('keyup', '#searchInput', function(e){
        e.preventDefault();
        oTable.draw();
    });

    $(document).on('change', '#searchDept', function(e){
        e.preventDefault();
        oTable.draw();
    });

    $(document).on('change', '#searchGroup', function(e){
        e.preventDefault();
        oTable.draw();
    });

    // เพิ่มเครื่องจักร — เปิด modal ฟอร์มเปล่า
    $(document).on('click', '#btn_add', function(e){
        e.preventDefault();
        $.ajax({
            url: "{{ route('machine.edit') }}",
            method: "GET",
            data: { id: null },
            success: function(response) {
                $('#result_detail').html(response.data);
                $('#machineModal').modal('show');
            }
        });
    });

    // แก้ไขเครื่องจักร — เปิด modal พร้อมข้อมูลเดิม
    $(document).on('click', '.btn_edit', function(e){
        e.preventDefault();
        var id = $(this).data('id');
        $.ajax({
            url: "{{ route('machine.edit') }}",
            method: "GET",
            data: { id: id },
            success: function(response) {
                $('#result_detail').html(response.data);
                $('#machineModal').modal('show');
            }
        });
    });

    // บันทึกเครื่องจักร — ฟอร์มถูกโหลดผ่าน AJAX จึงผูก delegation ที่ปุ่มบันทึก
    $(document).on('click', '#btn_machine_save', function(e) {
        e.preventDefault();
        var $btn = $(this);
        var formData = $('#machine_form').serialize();

        $btn.prop('disabled', true);
        $.ajax({
            url: "{{ route('machine.store') }}",
            method: "POST",
            dataType: 'json',
            data: formData,
            success: function(response) {
                if (response.status == 200) {
                    $('#machineModal').modal('hide');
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

    // ลบเครื่องจักร — ยืนยันก่อนลบ (hard delete)
    $(document).on('click', '.btn_delete', function(e){
        e.preventDefault();
        var id = $(this).data('id');

        Swal.fire({
            icon: 'warning',
            title: 'ยืนยันการลบ',
            text: 'ต้องการลบเครื่องจักรนี้ใช่หรือไม่?',
            showCancelButton: true,
            confirmButtonText: 'ลบ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: '#d33',
        }).then(function(result){
            if (!result.isConfirmed) return;

            $.ajax({
                url: "{{ route('machine.delete') }}",
                method: "POST",
                dataType: 'json',
                data: { _token: "{{ csrf_token() }}", id: id },
                success: function(response) {
                    if (response.status == 200) {
                        oTable.draw(false); // draw(false) = คงหน้า pagination เดิม (ไม่เด้งกลับหน้า 1)
                        Swal.fire({ icon: 'success', title: 'สำเร็จ', text: response.message,
                            timer: 1500, showConfirmButton: false });
                    } else {
                        Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: response.message || '' });
                    }
                },
                error: function(xhr) {
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด',
                        text: xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
                }
            });
        });
    });

</script>

<style>
    /* ลากจัดลำดับ (14/12/2569) */
    #dataTable .mc-col-drag { width: 80px; }
    #dataTable .mc-sort-no { display: inline-block; min-width: 1.75rem; margin-left: .25rem;
        font-weight: 600; vertical-align: middle; }
    #dataTable .mc-handle { cursor: grab; font-size: 1.25rem; color: #8592a3; }
    #dataTable .mc-handle:active { cursor: grabbing; }
    #dataTable.mc-drag-off .mc-handle { opacity: .25; cursor: not-allowed; }
    #dataTable tr.mc-ghost { background: #e7f4f4 !important; }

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
