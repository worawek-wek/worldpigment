@extends('./layout/main')

{{-- จอง / เบิก / จ่าย → เบิกเข้าผลิต (22/12/2569) — WhIssueController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    @include('warehouse._doc-list', ['docButton' => '<button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>เบิก</button>'])
</div>

<div class="modal fade modalHeadDecor" id="issModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>{{ $page['title'] }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 mb-2">
                    <div class="col-md-5"><label class="form-label" for="i_job">งานผลิต <span class="text-danger">*</span></label><select id="i_job" class="no-enhance"></select></div>
                    <div class="col-md-2"><label class="form-label" for="i_date">วันที่เบิก <span class="text-danger">*</span></label><input type="text" id="i_date" class="form-control"></div>
                    <div class="col-md-5"><label class="form-label" for="i_remark">หมายเหตุ</label><input type="text" id="i_remark" class="form-control" maxlength="255"></div>
                </div>
                <div id="i_info" class="mb-2"></div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light"><tr>
                            <th></th><th style="min-width:260px">วัตถุดิบ *</th><th style="min-width:160px">คลัง *</th><th style="min-width:200px">Lot</th><th class="text-end" style="min-width:110px">มีอยู่</th>
                            <th style="min-width:80px">ถุง</th><th style="min-width:80px">กก./ถุง</th><th style="min-width:90px">เศษ</th><th style="min-width:130px">จำนวนที่เบิก *</th>
                        </tr></thead>
                        <tbody id="issLines"></tbody>
                    </table>
                </div>
                <button type="button" class="btn btn-sm btn-label-primary" id="btn_line"><i class="ti ti-plus me-1"></i>เพิ่มรายการ</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึกการเบิก</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._doc-list-js', ['docSlug' => 'issue'])
@include('warehouse._job-js', ['slug' => 'issue'])
<script>
    var ISS_WH = {{ \Illuminate\Support\Js::from($warehouses->map(fn ($t, $id) => [$id, $t])->values()) }};
    var issKey = null, issSaving = false, issFormula = null;

    $(function () { whDate('#i_date', { maxDate: 'today' }); whJobSelect($('#i_job'), $('#issModal .modal-content')); });

    function issAddLine(preset) {
        var num = function (cls, dec, label, ro) { return '<td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma ' + cls + '" data-decimals="' + dec + '" aria-label="' + label + '"' + (ro ? ' readonly tabindex="-1"' : '') + '></td>'; };
        var wh = $('#issLines tr:last .i-wh').val() || (ISS_WH.length === 1 ? ISS_WH[0][0] : '');
        var $tr = $('<tr><td><button type="button" class="btn btn-sm btn-icon btn-label-danger i-del" title="ลบรายการ"><i class="ti ti-x ti-sm"></i></button></td>' +
            '<td><select class="i-item no-enhance" aria-label="วัตถุดิบ"></select></td>' +
            '<td><select class="form-select form-select-sm i-wh" aria-label="คลัง"><option value="">- เลือก -</option>' + ISS_WH.map(function (w) { return '<option value="' + w[0] + '">' + whEsc(w[1]) + '</option>'; }).join('') + '</select></td>' +
            '<td><select class="form-select form-select-sm i-lot" aria-label="Lot"><option value="">รับก่อนใช้ก่อน (FIFO)</option></select></td><td class="text-end i-have"></td>' +
            num('i-bags', 0, 'ถุง') + num('i-bw', 3, 'กิโลกรัมต่อถุง', true) + num('i-loose', 3, 'เศษ') + num('i-qty', 3, 'จำนวนที่เบิก') + '</tr>');
        $('#issLines').append($tr); $tr.find('.i-wh').val(wh);
        whItemSelect($tr.find('.i-item'), { parent: $('#issModal .modal-content') });
        if (preset) {
            $tr.find('.i-item').append(new Option(preset.text, preset.item_id, true, true));
            $tr.find('.i-qty').val(whNum(preset.qty)); issLoadStock($tr);
        }
        return $tr;
    }
    function issLoadStock($tr) {
        var id = $tr.find('.i-item').val();
        $.get("{{ route('warehouse.issue.item-stock') }}", { id: id }, function (r) {
            if ($tr.find('.i-item').val() != id) return;
            $tr.data('info', r);
            // คลังเริ่มต้น: คลังที่เลือกอยู่ถ้ามีของ ไม่งั้นคลังแรกที่มีของ (ลำดับ FIFO)
            var has = function (w) { return r.stock.some(function (s) { return s.wh == w; }) && ISS_WH.some(function (x) { return x[0] == w; }); };
            var cur = $tr.find('.i-wh').val();
            if (!has(cur)) { var f = r.stock.filter(function (s) { return has(s.wh); })[0]; if (f) $tr.find('.i-wh').val(f.wh); }
            issLots($tr);
        }, 'json').fail(whError);
    }
    function issRows($tr) { var i = $tr.data('info'), w = $tr.find('.i-wh').val(); return i ? i.stock.filter(function (s) { return s.wh == w; }) : []; }
    function issLots($tr) {
        $tr.find('.i-lot').html('<option value="">รับก่อนใช้ก่อน (FIFO)</option>' + issRows($tr).map(function (s, n) {
            return '<option value="' + n + '">' + whEsc((s.lot || 'ไม่มี Lot') + (s.grade ? ' เกรด ' + s.grade : '')) + ' (' + whNum(s.qty) + ')</option>'; }).join(''));
        issHave($tr);
    }
    function issHave($tr) {
        var info = $tr.data('info'); if (!info) { $tr.find('.i-have').text(''); return; }
        var rows = issRows($tr), n = $tr.find('.i-lot').val(), pick = n === '' ? null : rows[n];
        var have = pick ? pick.qty : rows.reduce(function (a, s) { return a + s.qty; }, 0);
        have = +have.toFixed(3);
        var bw = pick && pick.bag ? pick.bag : info.bag_weight || (rows[0] && rows[0].bag) || null;
        $tr.find('.i-bw').val(bw ? whNum(bw) : ''); $tr.find('.i-bags').prop('disabled', !bw);
        var over = (numVal($tr.find('.i-qty')) || 0) > have;
        $tr.data('have', have).find('.i-have').html('<span class="' + (over || !have ? 'text-danger fw-semibold' : '') + '">' + whNum(have) + '</span> <span class="small text-muted">' + whEsc(info.unit || '') + '</span>');
    }
    function issCalc($tr) {
        var b = numVal($tr.find('.i-bags')), l = numVal($tr.find('.i-loose')), bw = numVal($tr.find('.i-bw'));
        if (b === null && l === null) return;
        $tr.find('.i-qty').val(whNum((b || 0) * (bw || 0) + (l || 0)).replace(/^0$/, ''));
    }
    $(document).on('input', '.i-bags, .i-loose', function () { var $t = $(this).closest('tr'); issCalc($t); issHave($t); });
    $(document).on('input', '.i-qty', function () { var $t = $(this).closest('tr'); $t.find('.i-bags, .i-loose').val(''); issHave($t); });
    $(document).on('change', '.i-wh', function () { var $t = $(this).closest('tr'); issLots($t); issCalc($t); issHave($t); });
    $(document).on('change', '.i-lot', function () { var $t = $(this).closest('tr'); issHave($t); issCalc($t); issHave($t); });
    $(document).on('select2:select', '.i-item', function () { issLoadStock($(this).closest('tr')); });
    $(document).on('click', '.i-del', function () { $(this).closest('tr').find('.i-item').select2('destroy').end().remove(); if (!$('#issLines tr').length) issAddLine(); });
    $(document).on('click', '#btn_line', function () { issAddLine().find('.i-item').select2('open'); });

    $(document).on('click', '#btn_add', function () {
        issKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#i_job').val(null).trigger('change'); $('#i_remark').val(''); $('#i_info').empty(); issFormula = null;
        document.querySelector('#i_date')._flatpickr.setDate('today');
        $('#issLines').empty(); issAddLine(); $('#issModal').modal('show');
    });
    $(document).on('select2:select', '#i_job', function (e) {
        var id = e.params.data.id;
        $.get("{{ route('warehouse.issue.job') }}", { id: id }, function (r) {
            if ($('#i_job').val() != id) return;
            issFormula = r.formula;
            var h = '<div class="border rounded p-2">' + whJobInfo(r.job);
            if (r.issued.length) h += '<div class="small">เบิกไปแล้ว: ' + r.issued.map(function (x) { return whEsc(x.code) + ' ' + whNum(x.issued - x.returned) + ' ' + whEsc(x.unit || '') + (x.returned ? ' (คืนแล้ว ' + whNum(x.returned) + ')' : ''); }).join(' · ') + '</div>';
            if (r.formula.note) h += '<div class="small text-muted">' + whEsc(r.formula.note) + '</div>';
            else {
                h += '<div class="small">สูตร: ' + r.formula.lines.map(function (l) { return whEsc(l.code) + ' ' + whNum(l.percent) + '%'; }).join(' · ') + '</div>';
                var miss = r.formula.lines.filter(function (l) { return !l.item_id; });
                if (miss.length) h += '<div class="small text-danger">ยังไม่มีในทะเบียนสินค้า: ' + miss.map(function (l) { return whEsc(l.code) + ' (' + whNum(l.qty) + ')'; }).join(', ') + '</div>';
                if (miss.length < r.formula.lines.length) h += '<button type="button" class="btn btn-sm btn-label-primary mt-1" id="btn_formula"><i class="ti ti-list-check me-1"></i>ใส่รายการตามสูตร</button>';
            }
            $('#i_info').html(h + '</div>');
        }, 'json').fail(whError);
    });
    $(document).on('click', '#btn_formula', function () {
        // แทนที่เฉพาะแถวว่าง ไม่ทับรายการที่คีย์ไว้ · รหัสที่มีในใบแล้วไม่ใส่ซ้ำ
        $('#issLines tr').filter(function () { return !$(this).find('.i-item').val(); }).each(function () { $(this).find('.i-item').select2('destroy').end().remove(); });
        var have = $('#issLines .i-item').map(function () { return this.value; }).get();
        issFormula.lines.forEach(function (l) { if (l.item_id && have.indexOf(String(l.item_id)) < 0) issAddLine(l); });
        if (!$('#issLines tr').length) issAddLine();
    });

    $(document).on('click', '#btn_save', function () {
        if (issSaving) return;
        if (!$('#i_job').val()) { Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: 'กรุณาเลือกงานผลิต' }); return; }
        var trs = $('#issLines tr').removeClass('table-danger').filter(function () { return $(this).find('.i-item').val() || $(this).find('.i-qty').val(); });
        var lines = trs.map(function () {
            var $t = $(this), n = $t.find('.i-lot').val(), s = n === '' ? null : issRows($t)[n], q = numVal($t.find('.i-qty'));
            return { item_id: $t.find('.i-item').val(), warehouse_id: $t.find('.i-wh').val(), qty: q === null ? '' : q, lot: s ? [s.lot, s.grade] : null };
        }).get();
        issSaving = true; $('#btn_save').prop('disabled', true);
        $.post("{{ route('warehouse.issue.store') }}", { _token: WH_CSRF, request_key: issKey, planning_id: $('#i_job').val(), doc_date: $('#i_date').val(), remark: $('#i_remark').val(), lines: JSON.stringify(lines) }, function (res) {
            if (res.status != 200) { if (res.row != null) trs.eq(res.row).addClass('table-danger'); Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message }); return; }
            $('#issModal').modal('hide'); oTable.draw(); Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
        }, 'json').fail(whError).always(function () { issSaving = false; $('#btn_save').prop('disabled', false); });
    });
</script>
@endsection
