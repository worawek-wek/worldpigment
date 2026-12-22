@extends('./layout/main')

{{-- จอง / เบิก / จ่าย → คืนเข้าคลัง (22/12/2569) — WhReturnController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    @include('warehouse._doc-list', ['docButton' => '<button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>คืนของ</button>'])
</div>

<div class="modal fade modalHeadDecor" id="retModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>{{ $page['title'] }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 mb-2">
                    <div class="col-md-5"><label class="form-label" for="t_job">งานผลิตที่เบิกไป <span class="text-danger">*</span></label><select id="t_job" class="no-enhance"></select></div>
                    <div class="col-md-2"><label class="form-label" for="t_date">วันที่คืน <span class="text-danger">*</span></label><input type="text" id="t_date" class="form-control"></div>
                    <div class="col-md-5"><label class="form-label" for="t_remark">หมายเหตุ</label><input type="text" id="t_remark" class="form-control" maxlength="255"></div>
                </div>
                <div id="t_info" class="mb-2"></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light"><tr>
                            <th>วัตถุดิบ</th><th>Lot</th><th class="text-end">เบิกไป</th><th class="text-end">คืนแล้ว</th><th class="text-end">คืนได้อีก</th>
                            <th style="min-width:130px">จำนวนที่คืน</th><th>ถุง + เศษ</th><th style="min-width:160px">คืนเข้าคลัง</th><th style="min-width:150px">จุดเก็บ</th>
                        </tr></thead>
                        <tbody id="retLines"></tbody>
                    </table>
                </div>
                <div class="small text-muted">ใส่จำนวนเฉพาะรายการที่คืน ที่เหลือถือว่าใช้ในการผลิต</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึกการคืน</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._doc-list-js', ['docSlug' => 'return'])
@include('warehouse._job-js', ['slug' => 'return'])
<script>
    var RET_WH = {{ \Illuminate\Support\Js::from($warehouses->map(fn ($t, $id) => [$id, $t])->values()) }};
    var RET_LOC = @json((object) $locations);
    var retKey = null, retSaving = false;

    $(function () { whDate('#t_date', { maxDate: 'today' }); whJobSelect($('#t_job'), $('#retModal .modal-content')); });

    function retMsg(t) { $('#retLines').html('<tr><td colspan="9" class="text-center text-muted">' + whEsc(t) + '</td></tr>'); }
    function retLocOptions(wh) { return '<option value="">- ไม่ระบุ -</option>' + (RET_LOC[wh] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join(''); }
    $(document).on('click', '#btn_add', function () {
        retKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#t_job').val(null).trigger('change'); $('#t_remark').val(''); $('#t_info').empty(); retMsg('เลือกงานผลิตก่อน');
        document.querySelector('#t_date')._flatpickr.setDate('today'); $('#retModal').modal('show');
    });
    $(document).on('select2:select', '#t_job', function (e) {
        var id = e.params.data.id;
        $.get("{{ route('warehouse.return.job') }}", { id: id }, function (r) {
            if ($('#t_job').val() != id) return;
            $('#t_info').html('<div class="border rounded p-2">' + whJobInfo(r.job) + '</div>');
            if (!r.lots.length) { retMsg('งานนี้ไม่มีของที่คืนได้'); return; }
            $('#retLines').empty();
            r.lots.forEach(function (l) {
                var wh = RET_WH.some(function (w) { return w[0] == l.warehouse_id; }) ? l.warehouse_id : '';
                var $tr = $('<tr><td><strong>' + whEsc(l.code) + '</strong>' + (l.name !== l.code ? ' ' + whEsc(l.name) : '') + '</td><td>' + whEsc((l.lot || '-') + (l.grade ? ' (' + l.grade + ')' : '')) + '</td>' +
                    '<td class="text-end">' + whNum(l.issued) + '</td><td class="text-end">' + whNum(l.returned) + '</td><td class="text-end fw-semibold">' + whNum(l.remain) + ' ' + whEsc(l.unit || '') + '</td>' +
                    '<td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma t-qty" data-decimals="3" aria-label="จำนวนที่คืน"></td><td class="t-bags text-nowrap">-</td>' +
                    '<td><select class="form-select form-select-sm t-wh" aria-label="คลัง"><option value="">- เลือก -</option>' + RET_WH.map(function (w) { return '<option value="' + w[0] + '">' + whEsc(w[1]) + '</option>'; }).join('') + '</select></td>' +
                    '<td><select class="form-select form-select-sm t-loc" aria-label="จุดเก็บ">' + retLocOptions(wh) + '</select></td></tr>').data('line', l);
                $tr.find('.t-wh').val(wh); $tr.find('.t-loc').val(l.location_id || ''); if ($tr.find('.t-loc').val() === null) $tr.find('.t-loc').val('');
                $('#retLines').append($tr);
            });
        }, 'json').fail(whError);
    });
    $(document).on('input', '.t-qty', function () {
        var $t = $(this).closest('tr'), l = $t.data('line'), q = numVal(this) || 0, bags = l.bag ? Math.floor(+(q / l.bag).toFixed(6)) : 0;
        $(this).toggleClass('is-invalid', q > l.remain);
        $t.find('.t-bags').text(l.bag && q ? whNum(bags) + ' ถุง' + (q - bags * l.bag > 0.0005 ? ' + ' + whNum(q - bags * l.bag) : '') : '-');
    });
    $(document).on('change', '.t-wh', function () { $(this).closest('tr').find('.t-loc').html(retLocOptions(this.value)); });

    $(document).on('click', '#btn_save', function () {
        if (retSaving) return;
        if (!$('#t_job').val()) { Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: 'กรุณาเลือกงานผลิต' }); return; }
        var trs = $('#retLines tr').removeClass('table-danger').filter(function () { return numVal($(this).find('.t-qty')) > 0; });
        var lines = trs.map(function () { var $t = $(this); return { lot_id: $t.data('line').lot_id, qty: numVal($t.find('.t-qty')), warehouse_id: $t.find('.t-wh').val(), location_id: $t.find('.t-loc').val() }; }).get();
        retSaving = true; $('#btn_save').prop('disabled', true);
        $.post("{{ route('warehouse.return.store') }}", { _token: WH_CSRF, request_key: retKey, planning_id: $('#t_job').val(), doc_date: $('#t_date').val(), remark: $('#t_remark').val(), lines: JSON.stringify(lines) }, function (res) {
            if (res.status != 200) { if (res.row != null) trs.eq(res.row).addClass('table-danger'); Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message }); return; }
            $('#retModal').modal('hide'); oTable.draw(); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
        }, 'json').fail(whError).always(function () { retSaving = false; $('#btn_save').prop('disabled', false); });
    });
</script>
@endsection
