@extends('./layout/main')

{{-- ย้าย / ตรวจนับ / ปรับปรุง → ย้ายคลัง / ย้ายจุดเก็บ (22/12/2569) — WhTransferController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    @include('warehouse._doc-list', ['docButton' => '<button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>ย้าย</button>'])
</div>

<div class="modal fade modalHeadDecor" id="trfModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>{{ $page['title'] }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 mb-3 align-items-end">
                    <div class="col-md-3"><label class="form-label" for="m_wh">จากคลัง</label><select id="m_wh" class="form-select"><option value="">ทุกคลัง</option>@foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label" for="m_loc">จากจุดเก็บ</label><select id="m_loc" class="form-select"><option value="">ทุกจุดเก็บ</option></select></div>
                    <div class="col-md-5"><label class="form-label" for="m_item">สินค้า</label><select id="m_item" class="no-enhance"></select></div>
                    <div class="col-md-2"><button type="button" class="btn btn-label-primary w-100" id="btn_load">แสดงสต๊อก</button></div>
                    <div class="col-md-3"><label class="form-label" for="m_to">ย้ายไปคลัง (ใช้กับทุกรายการ)</label><select id="m_to" class="form-select"><option value="">- เลือก -</option>@foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
                    <div class="col-md-2"><label class="form-label" for="m_toloc">จุดเก็บปลายทาง</label><select id="m_toloc" class="form-select"><option value="">- ไม่ระบุ -</option></select></div>
                    <div class="col-md-2"><label class="form-label" for="m_date">วันที่ย้าย <span class="text-danger">*</span></label><input type="text" id="m_date" class="form-control"></div>
                    <div class="col-md-5"><label class="form-label" for="m_remark">หมายเหตุ</label><input type="text" id="m_remark" class="form-control" maxlength="255"></div>
                </div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead class="table-light"><tr><th></th><th>สินค้า</th><th>Lot</th><th>อยู่ที่</th><th class="text-end">มีอยู่</th><th style="min-width:180px">จำนวนที่ย้าย</th><th>ถุง + เศษ</th><th style="min-width:160px">ย้ายไปคลัง</th><th style="min-width:150px">จุดเก็บ</th></tr></thead>
                    <tbody id="trfLines"></tbody>
                </table></div>
                <div id="m_note" class="small text-muted"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึกการย้าย</button></div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._doc-list-js', ['docSlug' => 'transfer'])
<script>
    var TRF_WH = {{ \Illuminate\Support\Js::from($warehouses->map(fn ($t, $id) => [$id, $t])->values()) }};
    var TRF_LOC = @json((object) $locations);
    var mKey = null, mSaving = false;
    $(function () { whDate('#m_date', { maxDate: 'today' }); whItemSelect($('#m_item'), { all: true, allowClear: true, parent: $('#trfModal .modal-content') }); });
    function mLoc(wh, first) { return '<option value="">' + first + '</option>' + (TRF_LOC[wh] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join(''); }
    function mEmpty() { if (!$('#trfLines tr').length) $('#trfLines').html('<tr class="m-empty"><td colspan="9" class="text-center text-muted">เลือกคลังต้นทางหรือสินค้า แล้วกดแสดงสต๊อก</td></tr>'); }
    $(document).on('click', '#btn_add', function () {
        mKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#m_wh, #m_to, #m_remark').val(''); $('#m_loc').html(mLoc('', 'ทุกจุดเก็บ')); $('#m_toloc').html(mLoc('', '- ไม่ระบุ -')); $('#m_item').val(null).trigger('change'); $('#m_note').empty();
        document.querySelector('#m_date')._flatpickr.setDate('today'); $('#trfLines').empty(); mEmpty(); $('#trfModal').modal('show');
    });
    $(document).on('change', '#m_wh', function () { $('#m_loc').html(mLoc(this.value, 'ทุกจุดเก็บ')); });
    $(document).on('click', '#btn_load', function () {
        $.get("{{ route('warehouse.transfer.stock') }}", { warehouse_id: $('#m_wh').val(), location_id: $('#m_loc').val(), item_id: $('#m_item').val() }, function (r) {
            if (r.status != 200) { Swal.fire({ icon: 'warning', title: 'แสดงสต๊อกไม่ได้', text: r.message }); return; }
            $('#m_note').text(r.more ? 'แสดง 200 รายการแรก เลือกจุดเก็บหรือสินค้าเพื่อให้แคบลง' : (r.rows.length ? '' : 'ไม่มีสต๊อกตามเงื่อนไขนี้'));
            // เก็บแถวที่ใส่จำนวนไว้แล้ว เพิ่มเฉพาะแถวใหม่
            $('#trfLines tr').filter(function () { return !(numVal($(this).find('.m-qty')) > 0); }).remove();
            var have = $('#trfLines tr').map(function () { return $(this).data('line').id; }).get();
            r.rows.forEach(function (l) {
                if (have.indexOf(l.id) >= 0) return;
                var $t = $('<tr><td><button type="button" class="btn btn-sm btn-icon btn-label-danger m-del" title="ลบรายการ"><i class="ti ti-x ti-sm"></i></button></td><td><strong>' + whEsc(l.code) + '</strong>' + (l.name !== l.code ? ' ' + whEsc(l.name) : '') + '</td><td>' + whEsc((l.lot_no || '-') + (l.grade ? ' (' + l.grade + ')' : '')) + '</td>' +
                    '<td>' + whEsc(l.wh + (l.loc ? ' / ' + l.loc : '')) + '</td><td class="text-end">' + whNum(l.qty) + ' ' + whEsc(l.unit || '') + '</td>' +
                    '<td><div class="input-group input-group-sm"><input type="text" inputmode="decimal" class="form-control text-end js-comma m-qty" data-decimals="3" aria-label="จำนวนที่ย้าย"><button type="button" class="btn btn-outline-primary m-all">ทั้งหมด</button></div></td><td class="m-bags text-nowrap">-</td>' +
                    '<td><select class="form-select form-select-sm m-wh" aria-label="คลังปลายทาง"><option value="">- เลือก -</option>' + TRF_WH.map(function (w) { return '<option value="' + w[0] + '">' + whEsc(w[1]) + '</option>'; }).join('') + '</select></td><td><select class="form-select form-select-sm m-loc" aria-label="จุดเก็บปลายทาง"></select></td></tr>').data('line', l);
                var to = $('#m_to').val(); $t.find('.m-wh').val(to); $t.find('.m-loc').html(mLoc(to, '- ไม่ระบุ -')).val($('#m_toloc').val()); $('#trfLines').append($t);
            });
            mEmpty();
        }, 'json').fail(whError);
    });
    $(document).on('click', '.m-del', function () { $(this).closest('tr').remove(); mEmpty(); });
    $(document).on('click', '.m-all', function () { var $t = $(this).closest('tr'); $t.find('.m-qty').val(whNum($t.data('line').qty)).trigger('input'); });
    $(document).on('input', '.m-qty', function () {
        var $t = $(this).closest('tr'), l = $t.data('line'), q = numVal(this) || 0, b = l.bag_weight ? Math.floor(+(q / l.bag_weight).toFixed(6)) : 0;
        $(this).toggleClass('is-invalid', q > l.qty);
        $t.find('.m-bags').text(l.bag_weight && q ? whNum(b) + ' ถุง' + (q - b * l.bag_weight > 0.0005 ? ' + ' + whNum(q - b * l.bag_weight) : '') : '-');
    });
    $(document).on('change', '.m-wh', function () { $(this).closest('tr').find('.m-loc').html(mLoc(this.value, '- ไม่ระบุ -')); });
    $(document).on('change', '#m_to', function () { $('#m_toloc').html(mLoc(this.value, '- ไม่ระบุ -')); $('.m-wh').val(this.value).trigger('change'); });
    $(document).on('change', '#m_toloc', function () { var w = $('#m_to').val(), v = this.value; $('#trfLines tr').each(function () { if ($(this).find('.m-wh').val() == w) $(this).find('.m-loc').val(v); }); });
    $(document).on('click', '#btn_save', function () {
        if (mSaving) return;
        var trs = $('#trfLines tr').removeClass('table-danger').filter(function () { return numVal($(this).find('.m-qty')) > 0; });
        var lines = trs.map(function () { var $t = $(this); return { stock_id: $t.data('line').id, qty: numVal($t.find('.m-qty')), warehouse_id: $t.find('.m-wh').val(), location_id: $t.find('.m-loc').val() }; }).get();
        mSaving = true; $('#btn_save').prop('disabled', true);
        $.post("{{ route('warehouse.transfer.store') }}", { _token: WH_CSRF, request_key: mKey, doc_date: $('#m_date').val(), remark: $('#m_remark').val(), lines: JSON.stringify(lines) }, function (res) {
            if (res.status != 200) { if (res.row != null) trs.eq(res.row).addClass('table-danger'); Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message }); return; }
            $('#trfModal').modal('hide'); oTable.draw(); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
        }, 'json').fail(whError).always(function () { mSaving = false; $('#btn_save').prop('disabled', false); });
    });
</script>
@endsection
