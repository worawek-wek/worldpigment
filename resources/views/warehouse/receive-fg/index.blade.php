@extends('./layout/main')

{{-- รับเข้าคลัง → รับสินค้าสำเร็จรูปจากการผลิต (22/12/2569) — WhReceiveFgController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')

    <ul class="nav nav-pills mb-3" role="tablist">
        <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="tab" data-bs-target="#pane_pending" role="tab">รอรับเข้า</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#pane_docs" role="tab" id="tab_docs">เอกสารรับเข้า</button></li>
    </ul>
    <div class="tab-content p-0 shadow-none bg-transparent">
        <div class="tab-pane fade show active" id="pane_pending" role="tabpanel">
            <div class="card">
                <div class="card-header">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-3"><input id="p_search" type="text" class="form-control" placeholder="รหัส / Lot / เลขที่ใบเบิก / Order"></div>
                        <div class="col-md-2">
                            <select id="p_dept" class="form-select" aria-label="แผนก">
                                <option value="">ทุกแผนก</option>
                                @foreach ($depts as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3 d-flex gap-2">
                            <input id="p_from" type="text" class="form-control" placeholder="เข้าคลังจาก" aria-label="เข้าคลังจากวันที่">
                            <input id="p_to" type="text" class="form-control" placeholder="ถึง" aria-label="เข้าคลังถึงวันที่">
                        </div>
                        <div class="col-md-2">
                            <select id="p_view" class="form-select" aria-label="สถานะ"><option value="pending">รอรับเข้า</option><option value="skipped">ไม่ต้องรับ</option></select>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div id="p_summary"></div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-label-secondary p-pending" id="btn_skip" disabled>ไม่ต้องรับ</button>
                            <button type="button" class="btn btn-primary p-pending" id="btn_receive" disabled><i class="ti ti-package-import me-1"></i>รับเข้าที่เลือก (<span class="p-count">0</span>)</button>
                            <button type="button" class="btn btn-label-primary p-skipped d-none" id="btn_unskip" disabled>นำกลับมารอรับ (<span class="p-count">0</span>)</button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table id="pendTable" class="table table-striped table-hover w-100 text-nowrap">
                            <thead class="table-light"><tr>
                                <th style="width:36px"><input type="checkbox" class="form-check-input" id="p_all" aria-label="เลือกทั้งหน้า"></th>
                                <th>เวลาเข้าคลัง</th><th>เลขที่ใบเบิก</th><th>รหัสสินค้า</th><th>Lot</th><th>เกรด</th><th class="text-end">น้ำหนัก (กก.)</th><th>หมายเหตุหน้างาน</th><th>แผนก</th><th>เหตุผล</th>
                            </tr></thead>
                        </table>
                    </div>
                    <div class="small text-muted mt-2">รายการมาจากการ์ด "การเข้าคลัง" ในแผนการผลิต ถ้ารหัส Lot หรือน้ำหนักผิด ให้แก้ในแผนก่อนรับ · ของที่นับรวมในยอดยกมาแล้วให้กด "ไม่ต้องรับ" ไม่งั้นยอดจะซ้ำ</div>
                </div>
            </div>
        </div>
        <div class="tab-pane fade" id="pane_docs" role="tabpanel">@include('warehouse._doc-list')</div>
    </div>
</div>

<div class="modal fade modalHeadDecor" id="fgModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>รับสินค้าจากการผลิต</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if ($warehouses->isEmpty())
                    <div class="alert alert-warning">ยังไม่มีคลังที่เปิดใช้งาน — เพิ่มที่เมนู "ตั้งค่าคลังสินค้า → คลังสินค้า" ก่อน</div>
                @endif
                <div class="row gx-3 gy-2 mb-3">
                    <div class="col-md-2"><label class="form-label" for="g_date">วันที่รับเข้า <span class="text-danger">*</span></label><input type="text" id="g_date" class="form-control"></div>
                    <div class="col-md-3">
                        <label class="form-label" for="g_wh">คลัง (ใช้กับทุกรายการ)</label>
                        <select id="g_wh" class="form-select"><option value="">- เลือก -</option>@foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-3"><label class="form-label" for="g_loc">จุดเก็บ (ใช้กับทุกรายการ)</label><select id="g_loc" class="form-select"></select></div>
                    <div class="col-md-4"><label class="form-label" for="g_remark">หมายเหตุ</label><input type="text" id="g_remark" class="form-control" maxlength="255"></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light"><tr>
                            <th>สินค้า</th><th>Lot</th><th>เกรด</th><th class="text-end">น้ำหนัก (กก.)</th><th style="min-width:100px">กก./ถุง</th><th style="min-width:110px">ถุง + เศษ</th>
                            <th style="min-width:160px">คลัง *</th><th style="min-width:150px">จุดเก็บ</th><th style="min-width:130px">ต้นทุน/กก. *</th><th class="text-end" style="min-width:110px">มูลค่า</th>
                        </tr></thead>
                        <tbody id="fgLines"></tbody>
                        <tfoot><tr class="fw-semibold"><td colspan="3" class="text-end">รวม</td><td class="text-end" id="g_kg"></td><td colspan="5"></td><td class="text-end" id="g_total"></td></tr></tfoot>
                    </table>
                </div>
                <div class="small text-muted">ต้นทุนตั้งต้นมาจากเมนูราคาทุน · กก./ถุง อ่านจากหมายเหตุหน้างาน เช่น 201X25 ถ้าไม่มีใช้ค่าในทะเบียนสินค้า</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="btn_fg_save"><i class="ti ti-device-floppy me-1"></i>บันทึกรับเข้า</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._doc-list-js', ['docSlug' => 'receive-fg'])
<script>
    var FG_WH = {{ \Illuminate\Support\Js::from($warehouses->map(fn ($t, $id) => [$id, $t])->values()) }};
    var FG_LOC = @json((object) $locations);
    var pTable, pPicked = {}, fgKey = null, fgSaving = false;

    // ─────────── ตารางรอรับ ───────────
    function pSync() {
        var n = Object.keys(pPicked).length;
        $('.p-count').text(n); $('#btn_receive, #btn_skip, #btn_unskip').prop('disabled', !n);
        var $c = $('#pendTable .p-check:not(:disabled)');
        $('#p_all').prop('checked', $c.length > 0 && $c.filter(':checked').length === $c.length);
    }
    function pReload(keepPage) { pPicked = {}; pTable.draw(!keepPage); }
    $(function () {
        whDate('#p_from'); whDate('#p_to'); whDate('#g_date', { maxDate: 'today' });
        pTable = $('#pendTable').DataTable({
            processing: true, serverSide: true, searching: false, pageLength: 50, order: [], autoWidth: false,
            ajax: {
                url: "{{ route('warehouse.receive-fg.pending') }}",
                data: function (d) { d.search = $('#p_search').val(); d.dept = $('#p_dept').val(); d.date_from = $('#p_from').val(); d.date_to = $('#p_to').val(); d.view = $('#p_view').val(); }
            },
            columns: [
                { data: 'id', orderable: false, render: function (v, t, r) {
                    var ok = r.ready || $('#p_view').val() === 'skipped';
                    return '<input type="checkbox" class="form-check-input p-check" value="' + v + '"' + (ok ? '' : ' disabled title="ยังไม่มีน้ำหนักหรือรหัสสินค้าในแผน"') + ' aria-label="เลือกรายการ">'; } },
                { data: 'warehouse_datetime', name: 's.warehouse_datetime' }, { data: 'red_bill_code', name: 'p.red_bill_code', defaultContent: '-' },
                { data: 'itemno', name: 'p.itemno', render: function (v, t, r) { return (v || '-') + (v && !r.item_id ? ' <span class="badge bg-label-warning" title="รับเข้าแล้วระบบจะเพิ่มเข้าทะเบียนให้">ใหม่</span>' : ''); } },
                { data: 'lot', name: 'p.lot', defaultContent: '-' }, { data: 'warehouse_grade', name: 's.warehouse_grade', defaultContent: '-' },
                { data: 'weight_warehouse', name: 's.weight_warehouse', className: 'text-end fw-semibold' }, { data: 'warehouse_remark', name: 's.warehouse_remark', defaultContent: '-' },
                { data: 'dept', name: 'dept', defaultContent: '-' },
                { data: 'reason', name: 'k.reason', visible: false, render: function (v, t, r) { return (v || '') + (r.by_name ? ' (' + r.by_name + ')' : ''); } }
            ],
            language: { emptyTable: 'ไม่มีรายการ' },
            drawCallback: function () { $('#pendTable .p-check').each(function () { this.checked = !!pPicked[this.value]; }); pSync(); }
        });
        pTable.on('xhr.dt', function (e, s, json) {
            if (json && json.total_kg !== undefined) $('#p_summary').html('<strong>' + json.recordsFiltered + '</strong> รายการ · <strong>' + json.total_kg + '</strong> กก.');
        });
    });
    var pTimer = null;
    $(document).on('input', '#p_search', function () { clearTimeout(pTimer); pTimer = setTimeout(pReload, 400); });
    // เปลี่ยนเงื่อนไข = ล้างที่เลือกไว้ กันรับรายการที่มองไม่เห็น
    $(document).on('change', '#p_dept, #p_from, #p_to', function () { pReload(); });
    $(document).on('change', '#p_view', function () {
        var skipped = this.value === 'skipped';
        $('.p-pending').toggleClass('d-none', skipped); $('.p-skipped').toggleClass('d-none', !skipped);
        pTable.column(9).visible(skipped, false); pReload();
    });
    $(document).on('change', '.p-check', function () { if (this.checked) pPicked[this.value] = 1; else delete pPicked[this.value]; pSync(); });
    $(document).on('change', '#p_all', function () { var on = this.checked; $('#pendTable .p-check:not(:disabled)').each(function () { if (this.checked !== on) { this.checked = on; $(this).trigger('change'); } }); });
    $(document).on('whdoc:voided', function () { pReload(true); });
    $(document).on('shown.bs.tab', '#tab_docs', function () { oTable.columns.adjust(); });

    function pSkip(skip, reason) {
        $.post("{{ route('warehouse.receive-fg.skip') }}", { _token: WH_CSRF, ids: Object.keys(pPicked).join(','), skip: skip, reason: reason || '' }, function (res) {
            Swal.fire({ icon: res.status == 200 ? 'success' : 'warning', title: res.status == 200 ? 'สำเร็จ' : 'ทำรายการไม่ได้', text: res.message });
            if (res.status == 200) pReload();
        }, 'json').fail(whError);
    }
    $(document).on('click', '#btn_unskip', function () { pSkip(0); });
    $(document).on('click', '#btn_skip', function () {
        Swal.fire({
            icon: 'question', title: 'ไม่ต้องรับ ' + Object.keys(pPicked).length + ' รายการ?', text: 'รายการจะหายจากรอรับ และไม่มีผลกับสต๊อก นำกลับมาได้',
            input: 'text', inputLabel: 'เหตุผล', inputValue: 'นับรวมในยอดยกมาแล้ว', inputAttributes: { maxlength: 255 },
            inputValidator: function (v) { return $.trim(v) ? null : 'กรุณาระบุเหตุผล'; }, showCancelButton: true, confirmButtonText: 'ยืนยัน', cancelButtonText: 'ปิด'
        }).then(function (r) { if (r.isConfirmed) pSkip(1, r.value); });
    });

    // ─────────── ฟอร์มรับเข้า ───────────
    function fgLocOptions(wh) { return '<option value="">- ไม่ระบุ -</option>' + (FG_LOC[wh] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join(''); }
    function fgBag(qty, bw) {
        if (!(bw > 0)) return '-';
        var bags = Math.floor(+(qty / bw).toFixed(6)), loose = +(qty - bags * bw).toFixed(3);
        return whNum(bags) + ' ถุง' + (loose > 0 ? ' + ' + whNum(loose) : '');
    }
    function fgTotal() {
        var kg = 0, sum = 0;
        $('#fgLines tr').each(function () {
            var $t = $(this), q = $t.data('line').qty, a = q * (numVal($t.find('.g-cost')) || 0);
            $t.find('.g-amount').text(whNum(a, 2)); $t.find('.g-bags').text(fgBag(q, numVal($t.find('.g-bw')))); kg += q; sum += a;
        });
        $('#g_kg').text(whNum(kg)); $('#g_total').text(whNum(sum, 2));
    }
    $(document).on('click', '#btn_receive', function () {
        $('#btn_receive').prop('disabled', true);
        $.get("{{ route('warehouse.receive-fg.prepare') }}", { ids: Object.keys(pPicked).join(',') }, function (res) {
            if (res.status != 200) { Swal.fire({ icon: 'warning', title: 'เปิดฟอร์มไม่ได้', text: res.message }); if (res.reload) pReload(true); return; }
            fgKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
            document.querySelector('#g_date')._flatpickr.setDate('today'); $('#g_remark').val('');
            var only = FG_WH.length === 1 ? FG_WH[0][0] : '';
            $('#g_wh').val(only); $('#g_loc').html(fgLocOptions(only));
            var whOpt = '<option value="">- เลือก -</option>' + FG_WH.map(function (w) { return '<option value="' + w[0] + '">' + whEsc(w[1]) + '</option>'; }).join('');
            $('#fgLines').empty();
            res.lines.forEach(function (l) {
                var wh = l.warehouse_id && FG_WH.some(function (w) { return w[0] == l.warehouse_id; }) ? l.warehouse_id : only;
                var num = function (cls, dec, v, label) { return '<td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma ' + cls + '" data-decimals="' + dec + '" value="' + (v == null ? '' : whNum(v, dec === 4 ? 4 : null)) + '" aria-label="' + label + '"></td>'; };
                var $tr = $('<tr><td><strong>' + whEsc(l.code) + '</strong>' + (l.is_new ? ' <span class="badge bg-label-warning">เพิ่มเข้าทะเบียน</span>' : '') +
                    '<div class="small text-muted">' + whEsc((l.name !== l.code ? l.name + ' · ' : '') + (l.ref || '') + (l.remark ? ' · ' + l.remark : '')) + '</div></td>' +
                    '<td>' + whEsc(l.lot || '-') + '</td><td>' + whEsc(l.grade || '-') + '</td><td class="text-end fw-semibold">' + whNum(l.qty) + '</td>' +
                    num('g-bw', 3, l.bag_weight, 'กิโลกรัมต่อถุง') + '<td class="g-bags text-nowrap"></td>' +
                    '<td><select class="form-select form-select-sm g-wh" aria-label="คลัง">' + whOpt + '</select></td><td><select class="form-select form-select-sm g-loc" aria-label="จุดเก็บ">' + fgLocOptions(wh) + '</select></td>' +
                    num('g-cost', 4, l.cost, 'ต้นทุนต่อกิโลกรัม') + '<td class="text-end g-amount"></td></tr>').data('line', l);
                $tr.find('.g-wh').val(wh); $('#fgLines').append($tr);
            });
            fgTotal(); $('#fgModal').modal('show');
        }, 'json').fail(whError).always(pSync);
    });
    $(document).on('input', '.g-bw, .g-cost', fgTotal);
    $(document).on('change', '.g-wh', function () { $(this).closest('tr').find('.g-loc').html(fgLocOptions(this.value)); });
    $(document).on('change', '#g_wh', function () { $('#g_loc').html(fgLocOptions(this.value)); $('.g-wh').val(this.value).trigger('change'); });
    $(document).on('change', '#g_loc', function () {
        var wh = $('#g_wh').val(), loc = this.value;
        $('#fgLines tr').each(function () { if ($(this).find('.g-wh').val() == wh) $(this).find('.g-loc').val(loc); });
    });

    $(document).on('click', '#btn_fg_save', function () {
        if (fgSaving) return;
        var trs = $('#fgLines tr').removeClass('table-danger');
        var lines = trs.map(function () {
            var $t = $(this), l = $t.data('line'), n = function (c) { var v = numVal($t.find(c)); return v === null ? '' : v; };
            return { id: l.id, qty: l.qty, bag_weight: n('.g-bw'), unit_cost: n('.g-cost'), warehouse_id: $t.find('.g-wh').val(), location_id: $t.find('.g-loc').val() };
        }).get();
        var zero = lines.filter(function (l) { return l.unit_cost === 0; }).length;
        var post = function () {
            fgSaving = true; $('#btn_fg_save').prop('disabled', true);
            $.post("{{ route('warehouse.receive-fg.store') }}", { _token: WH_CSRF, request_key: fgKey, doc_date: $('#g_date').val(), remark: $('#g_remark').val(), lines: JSON.stringify(lines) }, function (res) {
                if (res.status != 200) {
                    if (res.row != null) trs.eq(res.row).addClass('table-danger');
                    Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message });
                    return;
                }
                $('#fgModal').modal('hide'); pReload(); oTable.draw();
                Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
            }, 'json').fail(whError).always(function () { fgSaving = false; $('#btn_fg_save').prop('disabled', false); });
        };
        if (!zero) { post(); return; }
        Swal.fire({ icon: 'question', title: 'ต้นทุนเป็น 0', text: 'มี ' + zero + ' รายการที่ต้นทุนเป็น 0 มูลค่าสต๊อกจะเป็น 0 ด้วย บันทึกต่อไหม?', showCancelButton: true, confirmButtonText: 'บันทึก', cancelButtonText: 'กลับไปแก้' })
            .then(function (r) { if (r.isConfirmed) post(); });
    });
</script>
@endsection
