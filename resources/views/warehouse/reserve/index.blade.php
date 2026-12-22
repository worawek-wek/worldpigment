@extends('./layout/main')

{{-- จอง / เบิก / จ่าย → จองสินค้า (22/12/2569) — WhReserveController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    <div class="card">
        <div class="card-header">
            <div class="row g-2 align-items-center">
                <div class="col-md-4"><input id="v_search" type="text" class="form-control" placeholder="ใบสั่งซื้อ / รหัสสินค้า / Lot"></div>
                <div class="col-md-2"><select id="v_status" class="form-select" aria-label="สถานะ"><option value="open">จองค้างอยู่</option><option value="closed">จ่ายครบ / ปลดแล้ว</option><option value="">ทั้งหมด</option></select></div>
                <div class="col-md text-end"><button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>จอง</button></div>
            </div>
        </div>
        <div class="card-body"><div class="table-responsive">
            <table id="resTable" class="table table-striped table-hover w-100 text-nowrap">
                <thead class="table-light"><tr><th class="text-center">จัดการ</th><th>ใบสั่งซื้อ</th><th>รหัสสินค้า</th><th>Lot</th><th>เกรด</th><th class="text-end">จอง</th><th class="text-end">จ่ายแล้ว</th><th class="text-end">ปลดจอง</th><th class="text-end">ค้าง</th><th>หน่วย</th><th>จองเมื่อ</th><th>ผู้จอง</th></tr></thead>
            </table>
        </div></div>
    </div>
</div>

<div class="modal fade modalHeadDecor" id="resModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>จองสินค้าให้ใบสั่งซื้อ</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 mb-2">
                    <div class="col-md-6"><label class="form-label" for="v_order">ใบสั่งซื้อ <span class="text-danger">*</span></label><select id="v_order" class="no-enhance"></select></div>
                    <div class="col-md-6"><label class="form-label" for="v_remark">หมายเหตุ</label><input type="text" id="v_remark" class="form-control" maxlength="255"></div>
                </div>
                <div id="v_info" class="mb-2"></div>
                <div class="table-responsive"><table class="table table-sm align-middle">
                    <thead class="table-light"><tr><th>สินค้า</th><th class="text-end">สั่ง</th><th class="text-end">จ่ายแล้ว</th><th class="text-end">จองแล้ว</th><th class="text-end">ว่างให้จอง</th><th style="min-width:220px">Lot</th><th style="min-width:130px">จำนวนที่จอง</th></tr></thead>
                    <tbody id="resLines"></tbody>
                </table></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึกการจอง</button></div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._order-js', ['slug' => 'reserve'])
<script>
    var vTable, vKey = null, vSaving = false;
    $(function () {
        whOrderSelect($('#v_order'), $('#resModal .modal-content'));
        vTable = $('#resTable').DataTable({
            processing: true, serverSide: true, searching: false, lengthChange: false, order: [], pageLength: 25,
            ajax: { url: "{{ route('warehouse.reserve.datatable') }}", data: function (d) { d.search = $('#v_search').val(); d.status = $('#v_status').val(); } },
            columns: [
                { data: 'id', orderable: false, className: 'text-center', render: function (v, t, r) { return r.is_open ? '<button type="button" class="btn btn-sm btn-label-danger btn_release" data-id="' + v + '" data-text="' + r.orderno + ' ' + r.code + ' ค้าง ' + r.open_qty + '">ปลดจอง</button>' :
                    (r.release_reason ? '<span class="small text-muted" title="' + r.release_reason + (r.released_by_name ? ' (' + r.released_by_name + ')' : '') + '">ปลดแล้ว</span>' : '<span class="small text-muted">จ่ายครบ</span>'); } },
                { data: 'orderno', name: 'r.orderno' }, { data: 'code', name: 'i.code' }, { data: 'lot_no', name: 'l.lot_no', defaultContent: '-' }, { data: 'grade', name: 'l.grade', defaultContent: '-' },
                { data: 'qty', name: 'r.qty', className: 'text-end' }, { data: 'qty_out', name: 'r.qty_out', className: 'text-end' }, { data: 'qty_released', name: 'r.qty_released', className: 'text-end' },
                { data: 'open_qty', name: 'open_qty', className: 'text-end fw-semibold' }, { data: 'unit', name: 'u.name' }, { data: 'created_at', name: 'r.created_at' }, { data: 'created_by_name', name: 'r.created_by_name', defaultContent: '-' }
            ], language: { emptyTable: 'ไม่มีรายการจอง' }
        });
    });
    var vTimer = null;
    $(document).on('input', '#v_search', function () { clearTimeout(vTimer); vTimer = setTimeout(function () { vTable.draw(); }, 400); });
    $(document).on('change', '#v_status', function () { vTable.draw(); });
    function vMsg(t) { $('#resLines').html('<tr><td colspan="7" class="text-center text-muted">' + whEsc(t) + '</td></tr>'); }
    $(document).on('click', '#btn_add', function () {
        vKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#v_order').val(null).trigger('change'); $('#v_remark').val(''); $('#v_info').empty(); vMsg('เลือกใบสั่งซื้อก่อน'); $('#resModal').modal('show');
    });
    // การจองไม่ผูกคลัง — รวม Lot + เกรดเดียวกันจากทุกคลัง
    function vLots(free) { var m = {}, o = []; free.forEach(function (s) { var k = JSON.stringify([s.lot, s.grade]); if (!m[k]) { m[k] = { lot: s.lot, grade: s.grade, qty: 0 }; o.push(m[k]); } m[k].qty = +(m[k].qty + s.qty).toFixed(3); }); return o; }
    $(document).on('select2:select', '#v_order', function (e) {
        var id = e.params.data.id;
        $.get("{{ route('warehouse.reserve.order') }}", { id: id }, function (r) {
            if ($('#v_order').val() != id) return;
            $('#v_info').html(whOrderInfo(r.order)); $('#resLines').empty();
            if (!r.lines.length) { vMsg('ใบสั่งซื้อนี้ไม่มีรายการสินค้า'); return; }
            var left = {}; // หลายแถวรหัสเดียวกันแบ่งของก้อนเดียวกัน
            r.lines.forEach(function (l) {
                var lots = vLots(l.free), free = lots.reduce(function (a, s) { return a + s.qty; }, 0);
                if (left[l.code] === undefined) left[l.code] = free;
                var q = l.sent ? 0 : whRemain(l.ordered - l.shipped - l.reserved, left[l.code]); left[l.code] -= q;
                $('#resLines').append($('<tr><td>' + whLineHead(l) + '</td><td class="text-end">' + whNum(l.ordered) + '</td><td class="text-end">' + whNum(l.shipped) + '</td><td class="text-end">' + whNum(l.reserved) + '</td><td class="text-end fw-semibold">' + whNum(free) + '</td>' +
                    '<td><select class="form-select form-select-sm v-lot" aria-label="Lot"' + (free ? '' : ' disabled') + '><option value="">รับก่อนจองก่อน</option>' + lots.map(function (s, n) { return '<option value="' + n + '">' + whLotText(s) + '</option>'; }).join('') + '</select></td>' +
                    '<td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma v-qty" data-decimals="3" aria-label="จำนวนที่จอง" value="' + (q ? whNum(q) : '') + '"' + (free ? '' : ' disabled') + '></td></tr>').data('line', l).data('lots', lots));
            });
        }, 'json').fail(whError);
    });
    $(document).on('click', '#btn_save', function () {
        if (vSaving) return;
        var trs = $('#resLines tr').removeClass('table-danger').filter(function () { return numVal($(this).find('.v-qty')) > 0; });
        var lines = trs.map(function () { var $t = $(this), n = $t.find('.v-lot').val(), s = n === '' ? null : $t.data('lots')[n]; return { order_line: $t.data('line').runno, qty: numVal($t.find('.v-qty')), lot: s ? [s.lot, s.grade] : null }; }).get();
        vSaving = true; $('#btn_save').prop('disabled', true);
        $.post("{{ route('warehouse.reserve.store') }}", { _token: WH_CSRF, request_key: vKey, orderno: $('#v_order').val(), remark: $('#v_remark').val(), lines: JSON.stringify(lines) }, function (res) {
            if (res.status != 200) { if (res.row != null) trs.eq(res.row).addClass('table-danger'); Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message }); return; }
            $('#resModal').modal('hide'); vTable.draw(); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
        }, 'json').fail(whError).always(function () { vSaving = false; $('#btn_save').prop('disabled', false); });
    });
    $(document).on('click', '.btn_release', function () {
        var id = $(this).data('id');
        Swal.fire({ icon: 'warning', title: 'ปลดจอง?', text: $(this).data('text'), input: 'text', inputLabel: 'เหตุผล', inputAttributes: { maxlength: 255 }, inputValidator: function (v) { return $.trim(v) ? null : 'กรุณาระบุเหตุผล'; }, showCancelButton: true, confirmButtonText: 'ปลดจอง', cancelButtonText: 'ปิด' }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post("{{ route('warehouse.reserve.release') }}", { _token: WH_CSRF, id: id, reason: r.value }, function (res) { Swal.fire({ icon: res.status == 200 ? 'success' : 'warning', title: res.status == 200 ? 'สำเร็จ' : 'ปลดจองไม่ได้', text: res.message }); vTable.draw(false); }, 'json').fail(whError);
        });
    });
</script>
@endsection
