@extends('./layout/main')

{{-- จอง / เบิก / จ่าย → จ่ายสินค้าออก (22/12/2569) — WhDispatchController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    @include('warehouse._doc-list', ['docButton' => '<button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>จ่ายสินค้า</button>'])
</div>

<div class="modal fade modalHeadDecor" id="dspModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>{{ $page['title'] }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 mb-2">
                    <div class="col-md-4"><label class="form-label" for="s_order">ใบสั่งซื้อ <span class="text-danger">*</span></label><select id="s_order" class="no-enhance"></select></div>
                    <div class="col-md-2"><label class="form-label" for="s_date">วันที่จ่าย <span class="text-danger">*</span></label><input type="text" id="s_date" class="form-control"></div>
                    <div class="col-md-2"><label class="form-label" for="s_ref">เลขที่ใบส่ง</label><input type="text" id="s_ref" class="form-control" maxlength="50"></div>
                    <div class="col-md-4"><label class="form-label" for="s_remark">หมายเหตุ</label><input type="text" id="s_remark" class="form-control" maxlength="255"></div>
                </div>
                <div id="s_info" class="mb-2"></div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead class="table-light"><tr><th>สินค้า</th><th class="text-end">สั่ง</th><th class="text-end">จ่ายแล้ว</th><th class="text-end">จองไว้</th><th style="min-width:160px">จ่ายจากคลัง</th><th style="min-width:220px">Lot</th><th class="text-end">มีให้จ่าย</th><th style="min-width:130px">จำนวนที่จ่าย</th></tr></thead>
                    <tbody id="dspLines"></tbody>
                </table></div>
                <div class="small text-muted">จ่ายได้หลายครั้งต่อใบสั่งซื้อ · ไม่ระบุ Lot ระบบใช้ของที่จองไว้ให้ใบนี้ก่อน แล้วจึงใช้ของที่รับเข้าก่อน · เลขที่ใบส่งและวันที่ลูกค้าได้รับในหน้า Order ยังต้องกรอกเอง</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึกการจ่าย</button></div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._doc-list-js', ['docSlug' => 'dispatch'])
@include('warehouse._order-js', ['slug' => 'dispatch'])
<script>
    var DSP_WH = {{ \Illuminate\Support\Js::from($warehouses->map(fn ($t, $id) => [$id, $t])->values()) }};
    var sKey = null, sSaving = false;
    $(function () { whDate('#s_date', { maxDate: 'today' }); whOrderSelect($('#s_order'), $('#dspModal .modal-content')); });
    function sMsg(t) { $('#dspLines').html('<tr><td colspan="8" class="text-center text-muted">' + whEsc(t) + '</td></tr>'); }
    $(document).on('click', '#btn_add', function () {
        sKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#s_order').val(null).trigger('change'); $('#s_ref, #s_remark').val(''); $('#s_info').empty(); sMsg('เลือกใบสั่งซื้อก่อน');
        document.querySelector('#s_date')._flatpickr.setDate('today'); $('#dspModal').modal('show');
    });
    function sRows($t) { var w = $t.find('.s-wh').val(); return $t.data('line').pick.filter(function (s) { return s.wh == w; }); }
    function sHave($t) {
        var rows = sRows($t), n = $t.find('.s-lot').val(), have = n === '' ? rows.reduce(function (a, s) { return a + s.qty; }, 0) : rows[n].qty;
        have = +have.toFixed(3); $t.data('have', have);
        $t.find('.s-have').html('<span class="' + ((numVal($t.find('.s-qty')) || 0) > have ? 'text-danger fw-semibold' : '') + '">' + whNum(have) + '</span>');
    }
    function sLots($t) { $t.find('.s-lot').html('<option value="">อัตโนมัติ (ที่จองไว้ → รับก่อนจ่ายก่อน)</option>' + sRows($t).map(function (s, n) { return '<option value="' + n + '">' + whLotText(s) + '</option>'; }).join('')); sHave($t); }
    $(document).on('select2:select', '#s_order', function (e) {
        var id = e.params.data.id;
        $.get("{{ route('warehouse.dispatch.order') }}", { id: id }, function (r) {
            if ($('#s_order').val() != id) return;
            $('#s_info').html(whOrderInfo(r.order)); $('#dspLines').empty();
            if (!r.lines.length) { sMsg('ใบสั่งซื้อนี้ไม่มีรายการสินค้า'); return; }
            var left = {};
            r.lines.forEach(function (l) {
                var first = l.pick.filter(function (s) { return DSP_WH.some(function (w) { return w[0] == s.wh; }); })[0], dis = first ? '' : ' disabled';
                var $t = $('<tr><td>' + whLineHead(l) + '</td><td class="text-end">' + whNum(l.ordered) + '</td><td class="text-end">' + whNum(l.shipped) + '</td><td class="text-end">' + whNum(l.reserved) + '</td>' +
                    '<td><select class="form-select form-select-sm s-wh" aria-label="คลัง"' + dis + '><option value="">- เลือก -</option>' + DSP_WH.map(function (w) { return '<option value="' + w[0] + '">' + whEsc(w[1]) + '</option>'; }).join('') + '</select></td>' +
                    '<td><select class="form-select form-select-sm s-lot" aria-label="Lot"' + dis + '></select></td><td class="text-end s-have"></td>' +
                    '<td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma s-qty" data-decimals="3" aria-label="จำนวนที่จ่าย"' + dis + '></td></tr>').data('line', l);
                $('#dspLines').append($t); $t.find('.s-wh').val(first ? first.wh : ''); sLots($t);
                // Lot ในใบสั่งซื้อมีของอยู่ = เลือกให้ (ยกเว้นรายการที่จองไว้ ให้ใช้ของที่จองก่อน)
                var m = sRows($t).findIndex(function (s) { return l.lot && !l.reserved && s.lot === l.lot; }); if (m >= 0) $t.find('.s-lot').val(m);
                sHave($t);
                var k = l.code + '|' + $t.find('.s-wh').val() + '|' + $t.find('.s-lot').val(); if (left[k] === undefined) left[k] = $t.data('have');
                var q = l.sent ? 0 : whRemain(l.ordered - l.shipped, left[k]); left[k] -= q;
                if (q) $t.find('.s-qty').val(whNum(q));
            });
        }, 'json').fail(whError);
    });
    $(document).on('change', '.s-wh', function () { sLots($(this).closest('tr')); });
    $(document).on('change', '.s-lot', function () { sHave($(this).closest('tr')); });
    $(document).on('input', '.s-qty', function () { sHave($(this).closest('tr')); });
    $(document).on('click', '#btn_save', function () {
        if (sSaving) return;
        var trs = $('#dspLines tr').removeClass('table-danger').filter(function () { return numVal($(this).find('.s-qty')) > 0; });
        var over = 0;
        var lines = trs.map(function () {
            var $t = $(this), l = $t.data('line'), n = $t.find('.s-lot').val(), s = n === '' ? null : sRows($t)[n], q = numVal($t.find('.s-qty'));
            if (l.shipped + q > l.ordered + 0.0005) over++;
            return { order_line: l.runno, qty: q, warehouse_id: $t.find('.s-wh').val(), lot: s ? [s.lot, s.grade] : null };
        }).get();
        var post = function () {
            sSaving = true; $('#btn_save').prop('disabled', true);
            $.post("{{ route('warehouse.dispatch.store') }}", { _token: WH_CSRF, request_key: sKey, orderno: $('#s_order').val(), doc_date: $('#s_date').val(), ref_no: $('#s_ref').val(), remark: $('#s_remark').val(), lines: JSON.stringify(lines) }, function (res) {
                if (res.status != 200) { if (res.row != null) trs.eq(res.row).addClass('table-danger'); Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message }); return; }
                $('#dspModal').modal('hide'); oTable.draw(); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
            }, 'json').fail(whError).always(function () { sSaving = false; $('#btn_save').prop('disabled', false); });
        };
        if (!over) { post(); return; }
        Swal.fire({ icon: 'question', title: 'จ่ายเกินที่สั่ง', text: 'มี ' + over + ' รายการที่จ่ายรวมแล้วเกินจำนวนในใบสั่งซื้อ บันทึกต่อไหม?', showCancelButton: true, confirmButtonText: 'บันทึก', cancelButtonText: 'กลับไปแก้' }).then(function (r) { if (r.isConfirmed) post(); });
    });
</script>
@endsection
