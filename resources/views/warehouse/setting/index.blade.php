@extends('./layout/main')

{{-- ระบบคลังสินค้า → ตั้งค่าคลังสินค้า — หน้ารายการที่ใช้ร่วมกันทุกเมนูในกลุ่มนี้ (21/12/2569)
     ข้อมูลจาก WarehouseMasterController::index(): $slug / $page (WarehouseController::PAGES) / $columns / $filters
     route = warehouse.<slug>.{datatable,edit,store,delete,toggle-status} · ฟอร์มแต่ละหน้าอยู่ที่ form-*.blade.php --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="small text-muted mb-1">
                            WH-คลังสินค้า <i class="ti ti-chevron-right"></i> {{ $page['group'] }}
                        </div>
                        <h3 class="mb-1"><i class="ti {{ $page['icon'] }} text-primary"></i> {{ $page['title'] }}</h3>
                        <p class="text-muted mb-0">{{ $page['desc'] }}</p>
                    </div>
                </div>
            </div>

            <div class="col-12 mt-4">
                <div class="card">
                    <div class="card-header">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-3">
                                <input id="searchInput" type="text" class="form-control" placeholder="ค้นหา...">
                            </div>
                            @foreach ($filters as [$fid, $fparam, $fall, $foptions])
                                <div class="col-md-3">
                                    <select id="{{ $fid }}" class="form-select wh-filter" data-param="{{ $fparam }}">
                                        <option value="">{{ $fall }}</option>
                                        @foreach ($foptions as $value => $text)
                                            <option value="{{ $value }}">{{ $text }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                            <div class="col-md-2">
                                <select id="searchStatus" class="form-select">
                                    <option value="">ทุกสถานะ</option>
                                    <option value="Y">เปิดใช้งาน</option>
                                    <option value="N">ปิดใช้งาน</option>
                                </select>
                            </div>
                            <div class="col-md-auto ms-auto text-end">
                                @isset($toolbarView)
                                    @include($toolbarView)
                                @endisset
                                <button type="button" class="btn btn-primary" id="btn_add">
                                    <i class="ti ti-plus me-1"></i> เพิ่มข้อมูล
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="dataTable" class="table table-striped table-hover w-100">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" style="width: 100px;">จัดการ</th>
                                        @foreach ($columns as $col)
                                            <th>{{ $col[2] }}</th>
                                        @endforeach
                                        <th class="text-center" style="width: 90px;">สถานะ</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade modalHeadDecor" id="whMasterModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>{{ $page['title'] }}</h5>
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
<script>
    var WH_URL = {
        datatable: "{{ route('warehouse.' . $slug . '.datatable') }}",
        edit:      "{{ route('warehouse.' . $slug . '.edit') }}",
        store:     "{{ route('warehouse.' . $slug . '.store') }}",
        del:       "{{ route('warehouse.' . $slug . '.delete') }}",
        toggle:    "{{ route('warehouse.' . $slug . '.toggle-status') }}"
    };
    var WH_CSRF = "{{ csrf_token() }}";

    // คอลัมน์จาก controller: [data, name, หัว, class, orderable]
    var whColumns = [{ className: 'text-center', data: 'btnaction', name: 'btnaction', orderable: false, searchable: false }];
    @foreach ($columns as $col)
        whColumns.push({ className: @json($col[3]), data: @json($col[0]), name: @json($col[1]), orderable: {{ $col[4] ? 'true' : 'false' }}, searchable: false });
    @endforeach
    whColumns.push({ className: 'text-center', data: 'status_switch', name: 'is_active', orderable: true, searchable: false });

    function whToast(icon, title) {
        Swal.fire({ icon: icon, title: title, toast: true, position: 'top-end', timer: 1500, showConfirmButton: false });
    }

    function whError(xhr) {
        Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
    }

    var oTable;
    $(document).ready(function () {
        oTable = $('#dataTable').DataTable({
            processing: true,
            serverSide: true,
            searching: false,
            lengthChange: false,
            responsive: true,
            ajax: {
                url: WH_URL.datatable,
                data: function (d) {
                    d.search = $('#searchInput').val();
                    d.status = $('#searchStatus').val();
                    $('.wh-filter').each(function () { d[$(this).data('param')] = $(this).val(); });
                }
            },
            columns: whColumns,
            order: [], // ลำดับเริ่มต้นมาจาก controller (defaultOrder)
        });
    });

    var whSearchTimer = null;
    $(document).on('keyup', '#searchInput', function () {
        clearTimeout(whSearchTimer);
        whSearchTimer = setTimeout(function () { oTable.draw(); }, 400);
    });
    $(document).on('change', '#searchStatus, .wh-filter', function () { oTable.draw(); });

    function whOpenForm(id) {
        $.get(WH_URL.edit, { id: id || null }, function (res) {
            $('#result_detail').html(res.data);
            $('#whMasterModal').modal('show');
        }).fail(whError);
    }
    $(document).on('click', '#btn_add', function (e) { e.preventDefault(); whOpenForm(null); });
    $(document).on('click', '.btn_edit', function (e) { e.preventDefault(); whOpenForm($(this).data('id')); });

    $(document).on('shown.bs.modal', '#whMasterModal', function () {
        $(this).find('input[type="text"]:not([readonly]), select').filter(':visible').first().trigger('focus');
    });

    // สลับสถานะจากตาราง
    $(document).on('change', '.switch_status', function () {
        var $sw = $(this);
        $sw.prop('disabled', true);
        $.post(WH_URL.toggle, { _token: WH_CSRF, id: $sw.data('id'), is_active: $sw.is(':checked') ? 'Y' : 'N' }, function (res) {
            if (res.status == 200) {
                whToast('success', res.message);
            } else {
                $sw.prop('checked', !$sw.is(':checked'));
                Swal.fire({ icon: 'warning', title: 'ทำรายการไม่ได้', text: res.message || '' });
            }
        }, 'json').fail(function (xhr) {
            $sw.prop('checked', !$sw.is(':checked'));
            whError(xhr);
        }).always(function () { $sw.prop('disabled', false); });
    });

    // ลบ
    $(document).on('click', '.btn_delete', function (e) {
        e.preventDefault();
        var id = $(this).data('id');
        Swal.fire({
            title: 'ยืนยันการลบ', text: 'ต้องการลบรายการนี้หรือไม่?', icon: 'warning',
            showCancelButton: true, confirmButtonText: 'ลบ', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#d33'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post(WH_URL.del, { _token: WH_CSRF, id: id }, function (res) {
                if (res.status == 200) {
                    oTable.draw(false);
                    whToast('success', res.message);
                } else {
                    Swal.fire({ icon: 'warning', title: 'ลบไม่ได้', text: res.message || '' });
                }
            }, 'json').fail(whError);
        });
    });

    // บันทึก — ฟอร์มโหลดผ่าน AJAX จึงผูกแบบ delegation
    function whSave() {
        var $btn = $('#btn_wh_save');
        $btn.prop('disabled', true);
        $.post(WH_URL.store, $('#wh_master_form').serialize(), function (res) {
            if (res.status == 200) {
                $('#whMasterModal').modal('hide');
                oTable.draw(false);
                Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message, timer: 1800, showConfirmButton: false });
            } else {
                Swal.fire({ icon: res.status == 422 ? 'warning' : 'error', title: res.status == 422 ? 'ข้อมูลไม่ถูกต้อง' : 'เกิดข้อผิดพลาด', text: res.message || '' });
            }
        }, 'json').fail(whError).always(function () { $btn.prop('disabled', false); });
    }
    $(document).on('click', '#btn_wh_save', function (e) { e.preventDefault(); whSave(); });
    // Enter ในช่องข้อความ = บันทึก (ไม่ submit ฟอร์มแบบปกติ)
    $(document).on('keydown', '#wh_master_form input', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); whSave(); }
    });
</script>

<style>
    .modalHeadDecor .modal-header { padding: 0; }
    .modalHeadDecor .modal-title { color: white; background-color: #54BAB9; position: relative; }
    .modalHeadDecor .modal-title::after { position: absolute; top: 0; content: ''; }
</style>

@isset($extraView)
    @include($extraView)
@endisset
@endsection
