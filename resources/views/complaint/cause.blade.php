@extends('./layout/main')

{{-- ระบบ Complaint & NCR → เมนูย่อย "สรุปสาเหตุ" (master tb_complaint_cause: code + ชื่อ) — 06/12/2569
     รายการที่เปิดใช้งานไปขึ้นในช่อง "สรุปสาเหตุ" ของ modal Complaint & NCR --}}
@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <h3 class="mb-1"><i class="ti ti-message-report text-primary"></i> สรุปสาเหตุ</h3>
                        <p class="text-muted mb-0">ตัวเลือกช่อง "สรุปสาเหตุ" ในฟอร์ม Complaint &amp; NCR</p>
                    </div>
                </div>
            </div>

            <div class="col-12 mt-4">
                <div class="card">
                    <div class="card-header">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-3">
                                <input id="searchInput" type="text" class="form-control" placeholder="ค้นหา Code / ชื่อ...">
                            </div>
                            <div class="col-md-3">
                                <select id="searchStatus" class="form-select">
                                    <option value="">ทุกสถานะ</option>
                                    <option value="Y">เปิดใช้งาน</option>
                                    <option value="N">ปิดใช้งาน</option>
                                </select>
                            </div>
                            <div class="col-md-3 ms-auto text-end">
                                <button type="button" class="btn btn-primary" id="btn_add">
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
                                        <th class="col-2">จัดการ</th>
                                        <th class="col-1">ลำดับ</th>
                                        <th class="col-2">Code</th>
                                        <th class="col-5">ชื่อ</th>
                                        <th class="col-2">สถานะ</th>
                                    </tr>
                                </thead>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade modalHeadDecor" id="causeModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti ti-message-report me-1"></i>สรุปสาเหตุ</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="result_detail"></div>
            </div>
        </div>
    </div>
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
                url: "{{ route('complaintcause.datatable') }}",
                data: function (d) {
                    d.search = $('#searchInput').val();
                    d.status = $('#searchStatus').val();
                }
            },
            columns: [
                { className: 'text-center', data: 'btnaction', name: 'btnaction', orderable: false, searchable: false },
                { className: 'text-center', data: 'sort', name: 'sort' },
                { className: 'text-center fw-semibold', data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { className: 'text-center', data: 'status_switch', name: 'is_active', searchable: false },
            ],
            order: [],
        });
    });

    $(document).on('keyup', '#searchInput', function () { oTable.draw(); });
    $(document).on('change', '#searchStatus', function () { oTable.draw(); });

    function causeOpenForm(id) {
        $.get("{{ route('complaintcause.edit') }}", { id: id || null }, function (res) {
            $('#result_detail').html(res.data);
            $('#causeModal').modal('show');
        });
    }
    $(document).on('click', '#btn_add', function (e) { e.preventDefault(); causeOpenForm(null); });
    $(document).on('click', '.btn_edit', function (e) { e.preventDefault(); causeOpenForm($(this).data('id')); });
    $('#causeModal').on('shown.bs.modal', function () { $('#cause_code').trigger('focus'); });

    $(document).on('change', '.switch_status', function () {
        var $sw = $(this);
        $sw.prop('disabled', true);
        $.post("{{ route('complaintcause.toggle-status') }}", {
            _token: "{{ csrf_token() }}", id: $sw.data('id'), is_active: $sw.is(':checked') ? 'Y' : 'N'
        }).done(function (res) {
            if (res.status == 200) {
                Swal.fire({ icon: 'success', title: res.message, toast: true, position: 'top-end', timer: 1500, showConfirmButton: false });
            } else {
                $sw.prop('checked', !$sw.is(':checked'));
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: res.message || '' });
            }
        }).fail(function () {
            $sw.prop('checked', !$sw.is(':checked'));
            Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
        }).always(function () { $sw.prop('disabled', false); });
    });

    $(document).on('click', '.btn_delete', function (e) {
        e.preventDefault();
        var id = $(this).data('id');
        Swal.fire({
            title: 'ยืนยันการลบ',
            text: 'เรื่องเดิมที่บันทึก Code นี้ไว้จะไม่เปลี่ยน แต่จะเลือก Code นี้จากรายการไม่ได้อีก',
            icon: 'warning', showCancelButton: true,
            confirmButtonText: 'ลบ', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#d33',
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post("{{ route('complaintcause.delete') }}", { _token: "{{ csrf_token() }}", id: id }, function (res) {
                if (res.status == 200) {
                    oTable.draw(false);
                    Swal.fire({ icon: 'success', title: res.message, toast: true, position: 'top-end', timer: 1500, showConfirmButton: false });
                } else {
                    Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: res.message || '' });
                }
            });
        });
    });

    $(document).on('click', '#btn_cause_save', function (e) {
        e.preventDefault();
        var $btn = $(this).prop('disabled', true);
        $.post("{{ route('complaintcause.store') }}", $('#cause_form').serialize())
            .done(function (res) {
                if (res.status == 200) {
                    $('#causeModal').modal('hide');
                    oTable.draw(false);
                    Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message, timer: 1800, showConfirmButton: false });
                } else {
                    Swal.fire({ icon: res.status == 422 ? 'warning' : 'error', title: res.status == 422 ? 'ข้อมูลไม่ถูกต้อง' : 'เกิดข้อผิดพลาด', text: res.message || '' });
                }
            })
            .fail(function (xhr) {
                Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: xhr.responseJSON?.message || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
            })
            .always(function () { $btn.prop('disabled', false); });
    });
</script>

<style>
    .modalHeadDecor .modal-title { color: white; background-color: #54BAB9; position: relative; }
</style>
@endsection
