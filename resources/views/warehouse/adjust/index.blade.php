@extends('./layout/main')

{{-- ปรับปรุงยอดสต๊อก (mode = adjust) / อนุมัติปรับปรุงยอด (mode = adjust-approve) — WhAdjustController (22/12/2569) --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    <div class="card">
        <div class="card-header">
            <div class="row g-2 align-items-center">
                <div class="col-md-4"><input id="a_search" type="text" class="form-control" placeholder="เลขที่ / รหัสสินค้า / Lot / หมายเหตุ"></div>
                <div class="col-md-2"><select id="a_status" class="form-select" aria-label="สถานะ"><option value="">ทุกสถานะ</option>@foreach (\App\Services\WhAdjust::STATUSES as $k => $st)<option value="{{ $k }}" @selected($mode === 'adjust-approve' && $k === 'pending')>{{ $st[0] }}</option>@endforeach</select></div>
                @if ($mode === 'adjust')<div class="col-md text-end"><button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>ขอปรับปรุงยอด</button></div>@endif
            </div>
        </div>
        <div class="card-body"><div class="table-responsive">
            <table id="adjTable" class="table table-striped table-hover w-100 text-nowrap">
                <thead class="table-light"><tr><th class="text-center">จัดการ</th><th>เลขที่</th><th>วันที่ปรับ</th><th>เหตุผล</th><th>หมายเหตุ</th><th class="text-center">รายการ</th><th class="text-end">มูลค่าที่เปลี่ยน</th><th class="text-center">สถานะ</th><th>ผู้ขอ</th><th>ผู้อนุมัติ</th></tr></thead>
            </table>
        </div></div>
    </div>
</div>

<div class="modal fade modalHeadDecor" id="adjViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="ti ti-file-text me-1"></i>ใบขอปรับปรุงยอด</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body" id="adjView"></div>
    </div></div>
</div>

@if ($mode === 'adjust')
<div class="modal fade modalHeadDecor" id="adjModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>ขอปรับปรุงยอด</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 mb-3 align-items-end">
                    <div class="col-md-2"><label class="form-label" for="a_date">วันที่ปรับ <span class="text-danger">*</span></label><input type="text" id="a_date" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label" for="a_reason">เหตุผล <span class="text-danger">*</span></label><select id="a_reason" class="form-select"><option value="">- เลือก -</option>@foreach ($reasons as $r)<option>{{ $r }}</option>@endforeach</select></div>
                    <div class="col-md-7"><label class="form-label" for="a_remark">รายละเอียด</label><input type="text" id="a_remark" class="form-control" maxlength="200"></div>
                    <div class="col-md-3"><label class="form-label" for="a_wh">คลัง</label><select id="a_wh" class="form-select"><option value="">ทุกคลัง</option>@foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="col-md-5"><label class="form-label" for="a_item">สินค้า</label><select id="a_item" class="no-enhance"></select></div>
                    <div class="col-md-2"><button type="button" class="btn btn-label-primary w-100" id="btn_load">แสดงสต๊อก</button></div>
                    <div class="col-md-2"><button type="button" class="btn btn-label-secondary w-100" id="btn_new_line" title="ของที่พบแต่ไม่มียอดในระบบ">เพิ่มของที่ไม่มีในระบบ</button></div>
                </div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead class="table-light"><tr><th></th><th style="min-width:260px">สินค้า</th><th style="min-width:180px">Lot / เกรด</th><th style="min-width:200px">คลัง / จุดเก็บ</th><th class="text-end">ในระบบ</th><th style="min-width:130px">ยอดที่ถูกต้อง</th><th class="text-end">ผลต่าง</th><th style="min-width:110px">ต้นทุน/หน่วย</th></tr></thead>
                    <tbody id="adjLines"></tbody>
                </table></div>
                <div class="small text-muted" id="a_note"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-send me-1"></i>ส่งขออนุมัติ</button></div>
        </div>
    </div>
</div>
@endif
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    var aTable;
    $(function () {
        aTable = $('#adjTable').DataTable({
            processing: true, serverSide: true, searching: false, lengthChange: false, order: [],
            ajax: { url: "{{ route('warehouse.' . $mode . '.datatable') }}", data: function (d) { d.search = $('#a_search').val(); d.status = $('#a_status').val(); } },
            columns: [
                { data: 'id', orderable: false, className: 'text-center', render: function (v) { return '<button type="button" class="btn btn-sm btn-icon btn-label-info a-view" data-id="' + v + '" title="ดูรายละเอียด"><i class="ti ti-eye ti-sm"></i></button>'; } },
                { data: 'adjust_no', name: 'a.adjust_no' }, { data: 'adjust_date', name: 'a.adjust_date' }, { data: 'reason', name: 'a.reason' }, { data: 'remark', name: 'a.remark', defaultContent: '-' },
                { data: 'line_count', name: 'line_count', className: 'text-center' }, { data: 'amount', name: 'amount', className: 'text-end' }, { data: 'status_label', name: 'a.status', className: 'text-center' },
                { data: 'created_by_name', name: 'a.created_by_name', defaultContent: '-' }, { data: 'decided_by_name', name: 'a.decided_by_name', defaultContent: '-' }
            ], language: { emptyTable: 'ไม่มีใบขอปรับปรุงยอด' }
        });
    });
    var aTimer = null;
    $(document).on('input', '#a_search', function () { clearTimeout(aTimer); aTimer = setTimeout(function () { aTable.draw(); }, 400); });
    $(document).on('change', '#a_status', function () { aTable.draw(); });
    $(document).on('click', '.a-view', function () {
        $.get("{{ route('warehouse.' . $mode . '.show') }}", { id: $(this).data('id') }, function (r) { $('#adjView').html(r.data); $('#adjViewModal').modal('show'); }, 'json').fail(whError);
    });
</script>
@if ($mode === 'adjust-approve')
<script>
    $(document).on('click', '.btn_decide', function () {
        var $b = $(this), ok = $b.data('action') === 'approve';
        Swal.fire({
            target: document.getElementById('adjViewModal'), heightAuto: false, icon: ok ? 'question' : 'warning', title: (ok ? 'อนุมัติ ' : 'ไม่อนุมัติ ') + $b.data('no') + '?', text: ok ? 'ยอดสต๊อกจะเปลี่ยนทันที และยกเลิกภายหลังไม่ได้' : '',
            input: 'text', inputLabel: ok ? 'ความเห็น (ไม่บังคับ)' : 'เหตุผล', inputAttributes: { maxlength: 255 }, inputValidator: function (v) { return ok || $.trim(v) ? null : 'กรุณาระบุเหตุผล'; },
            showCancelButton: true, confirmButtonText: ok ? 'อนุมัติ' : 'ไม่อนุมัติ', cancelButtonText: 'ปิด'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post("{{ route('warehouse.adjust-approve.decide') }}", { _token: WH_CSRF, id: $b.data('id'), action: $b.data('action'), remark: r.value }, function (res) {
                if (res.status != 200) { Swal.fire({ icon: 'warning', title: 'ทำรายการไม่ได้', text: res.message }); return; }
                $('#adjViewModal').modal('hide'); aTable.draw(false); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
            }, 'json').fail(whError);
        });
    });
</script>
@else
<script>
    var ADJ_LOC = @json((object) $locations), aKey = null, aSaving = false;
    $(function () { whDate('#a_date', { maxDate: 'today' }); whItemSelect($('#a_item'), { all: true, allowClear: true, parent: $('#adjModal .modal-content') }); });
    function aEmpty() { if (!$('#adjLines tr').length) $('#adjLines').html('<tr class="a-empty"><td colspan="8" class="text-center text-muted">เลือกคลังหรือสินค้าแล้วกดแสดงสต๊อก จากนั้นใส่ยอดที่ถูกต้องเฉพาะรายการที่จะปรับ</td></tr>'); }
    $(document).on('click', '#btn_add', function () {
        aKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#a_reason, #a_remark, #a_wh').val(''); $('#a_reason, #a_wh').trigger('change'); $('#a_item').val(null).trigger('change'); $('#a_note').empty(); $('#adjLines').empty(); aEmpty();
        document.querySelector('#a_date')._flatpickr.setDate('today'); $('#adjModal').modal('show');
    });
    function aDone($t) { return $t.data('line') ? $.trim($t.find('.a-qty').val()) !== '' : $t.hasClass('a-new'); }
    $(document).on('click', '#btn_load', function () {
        $.get("{{ route('warehouse.adjust.stock') }}", { warehouse_id: $('#a_wh').val(), item_id: $('#a_item').val() }, function (r) {
            if (r.status != 200) { Swal.fire({ icon: 'warning', title: 'แสดงสต๊อกไม่ได้', text: r.message }); return; }
            $('#a_note').text(r.more ? 'แสดง 200 รายการแรก เลือกสินค้าเพื่อให้แคบลง' : (r.rows.length ? '' : 'ไม่มีสต๊อกตามเงื่อนไขนี้'));
            $('#adjLines tr').filter(function () { return !aDone($(this)); }).remove();
            var have = $('#adjLines tr').map(function () { return ($(this).data('line') || {}).id; }).get();
            r.rows.forEach(function (l) {
                if (have.indexOf(l.id) >= 0) return;
                $('#adjLines').append($('<tr><td><button type="button" class="btn btn-sm btn-icon btn-label-danger a-del" title="ลบรายการ"><i class="ti ti-x ti-sm"></i></button></td><td><strong>' + whEsc(l.code) + '</strong>' + (l.name !== l.code ? ' ' + whEsc(l.name) : '') + '</td><td>' + whEsc((l.lot_no || '-') + (l.grade ? ' (' + l.grade + ')' : '')) + '</td><td>' + whEsc(l.wh + (l.loc ? ' / ' + l.loc : '')) + '</td>' +
                    '<td class="text-end">' + whNum(l.qty) + ' ' + whEsc(l.unit || '') + '</td><td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma a-qty" data-decimals="3" aria-label="ยอดที่ถูกต้อง"></td><td class="text-end a-diff"></td><td class="text-muted small">ตาม Lot เดิม</td></tr>').data('line', l));
            });
            aEmpty();
        }, 'json').fail(whError);
    });
    $(document).on('click', '#btn_new_line', function () {
        $('#adjLines .a-empty').remove();
        var $t = $('<tr class="a-new"><td><button type="button" class="btn btn-sm btn-icon btn-label-danger a-del" title="ลบรายการ"><i class="ti ti-x ti-sm"></i></button></td><td><select class="no-enhance n-item"></select></td>' +
            '<td><div class="d-flex gap-1"><input type="text" class="form-control form-control-sm n-lot" maxlength="50" placeholder="Lot" aria-label="Lot"><input type="text" class="form-control form-control-sm n-grade" maxlength="20" placeholder="เกรด" aria-label="เกรด" style="width:70px"></div></td>' +
            '<td><div class="d-flex flex-column gap-1"><select class="form-select form-select-sm no-enhance n-wh" aria-label="คลัง">' + $('#a_wh').html().replace('ทุกคลัง', '- คลัง -') + '</select><select class="form-select form-select-sm no-enhance n-loc" aria-label="จุดเก็บ"><option value="">- จุดเก็บ -</option></select></div></td>' +
            '<td class="text-end">0</td><td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma a-qty" data-decimals="3" aria-label="ยอดที่ถูกต้อง"></td><td class="text-end a-diff"></td><td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma n-cost" data-decimals="4" aria-label="ต้นทุนต่อหน่วย"></td></tr>');
        $('#adjLines').prepend($t); $t.find('.n-wh').val($('#a_wh').val()).trigger('change');
        whItemSelect($t.find('.n-item'), { parent: $('#adjModal .modal-content') });
    });
    $(document).on('change', '.n-wh', function () { $(this).closest('tr').find('.n-loc').html('<option value="">- จุดเก็บ -</option>' + (ADJ_LOC[this.value] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join('')); });
    $(document).on('select2:select', '.n-item', function (e) {
        var $t = $(this).closest('tr'), id = e.params.data.id;
        $.get("{{ route('warehouse.adjust.item-cost') }}", { id: id }, function (r) {
            if ($t.find('.n-item').val() != id) return;
            $t.find('.n-cost').val(whNum(r.cost, 2)); if (!$t.find('.n-wh').val() && r.warehouse_id) $t.find('.n-wh').val(r.warehouse_id).trigger('change');
        }, 'json').fail(whError);
    });
    $(document).on('click', '.a-del', function () { $(this).closest('tr').remove(); aEmpty(); });
    $(document).on('input', '.a-qty', function () {
        var $t = $(this).closest('tr'), l = $t.data('line'), d = $.trim(this.value) === '' ? null : +((numVal(this) || 0) - (l ? l.qty : 0)).toFixed(3);
        $t.find('.a-diff').html(d ? '<span class="fw-semibold text-' + (d < 0 ? 'danger' : 'success') + '">' + (d > 0 ? '+' : '') + whNum(d) + '</span>' : '');
    });
    $(document).on('click', '#btn_save', function () {
        if (aSaving) return;
        var trs = $('#adjLines tr').removeClass('table-danger').filter(function () { return aDone($(this)); });
        var lines = trs.map(function () {
            var $t = $(this), l = $t.data('line');
            return l ? { stock_id: l.id, from: l.qty, to: $t.find('.a-qty').val() }
                : { item_id: $t.find('.n-item').val(), lot_no: $t.find('.n-lot').val(), grade: $t.find('.n-grade').val(), warehouse_id: $t.find('.n-wh').val(), location_id: $t.find('.n-loc').val(), qty: $t.find('.a-qty').val(), cost: $t.find('.n-cost').val() };
        }).get();
        aSaving = true; $('#btn_save').prop('disabled', true);
        $.post("{{ route('warehouse.adjust.store') }}", { _token: WH_CSRF, request_key: aKey, adjust_date: $('#a_date').val(), reason: $('#a_reason').val(), remark: $('#a_remark').val(), lines: JSON.stringify(lines) }, function (res) {
            if (res.status != 200) { if (res.row != null) trs.eq(res.row).addClass('table-danger'); Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message }); return; }
            $('#adjModal').modal('hide'); aTable.draw(); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
        }, 'json').fail(whError).always(function () { aSaving = false; $('#btn_save').prop('disabled', false); });
    });
</script>
@endif
@endsection
