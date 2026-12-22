@extends('./layout/main')

{{-- ตรวจนับสต๊อก — ใส่ยอดนับ / ดูผล (22/12/2569) — WhCountController::sheet() --}}
@php
    $counting = $c->status === 'counting';
    [$stText, $stColor] = \App\Services\WhCount::STATUSES[$c->status];
    $num = fn ($v) => \App\Services\WhStock::num($v);
@endphp
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    <div class="card">
        <div class="card-header">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <a href="{{ route('warehouse.count.index') }}" class="small"><i class="ti ti-chevron-left ti-xs"></i>รายการใบตรวจนับ</a>
                    <h4 class="mb-1">{{ $c->count_no }} <span class="badge bg-label-{{ $stColor }}">{{ $stText }}</span></h4>
                    <div>{{ $scope }} · วันที่ {{ \Carbon\Carbon::parse($c->count_date)->format('d/m/Y') }}{{ $c->remark ? ' · ' . $c->remark : '' }}</div>
                    <div class="small text-muted">สร้างโดย {{ $c->created_by_name ?? '-' }} เมื่อ {{ \Carbon\Carbon::parse($c->created_at)->format('d/m/Y H:i') }}@if ($c->done_at) · {{ $stText }}โดย {{ $c->done_by_name ?? '-' }} เมื่อ {{ \Carbon\Carbon::parse($c->done_at)->format('d/m/Y H:i') }}@endif</div>
                    @if ($c->status === 'done')<div>{{ $c->adjust_no ? 'ใบขอปรับปรุงยอด ' . $c->adjust_no . ' (' . \App\Services\WhAdjust::STATUSES[$c->adjust_status][0] . ')' : 'ยอดตรงทุกรายการ ไม่ต้องปรับ' }}</div>@endif
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-label-primary" href="{{ route('warehouse.count.pdf', ['id' => $c->id]) }}" target="_blank"><i class="ti ti-printer me-1"></i>พิมพ์ใบนับ</a>
                    @if ($counting)
                        <button type="button" class="btn btn-label-danger" id="btn_cancel">ยกเลิกใบ</button>
                        <button type="button" class="btn btn-label-secondary" id="btn_extra"><i class="ti ti-plus me-1"></i>พบของที่ไม่มีในใบ</button>
                        <button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึก</button>
                        <button type="button" class="btn btn-success" id="btn_finish"><i class="ti ti-check me-1"></i>สรุปผล</button>
                    @endif
                </div>
            </div>
            <div class="row g-2 mt-2 align-items-center">
                <div class="col-md-4"><input id="s_find" type="text" class="form-control" placeholder="หารหัส / Lot / จุดเก็บในใบนี้"></div>
                <div class="col-md-3"><select id="s_show" class="form-select no-enhance" aria-label="แสดง"><option value="">ทุกรายการ</option>@if ($counting)<option value="todo">ยังไม่ได้นับ</option>@endif<option value="diff">เฉพาะที่มีผลต่าง</option></select></div>
                <div class="col-md" id="s_sum"></div>
            </div>
        </div>
        <div class="card-body"><div class="table-responsive">
            <table class="table table-sm align-middle text-nowrap">
                <thead class="table-light"><tr><th>#</th><th>จุดเก็บ</th><th>สินค้า</th><th>Lot</th><th>เกรด</th><th class="text-end">ในระบบ</th><th style="min-width:140px" class="text-end">นับได้</th><th>หน่วย</th><th class="text-end">ผลต่าง</th><th></th></tr></thead>
                <tbody id="cntLines">
                    @forelse ($lines as $l)
                        <tr data-id="{{ $l->id }}" data-sys="{{ (float) $l->system_qty }}">
                            <td>{{ $loop->iteration }}</td><td>{{ $l->loc ?? '-' }}</td><td><strong>{{ $l->code }}</strong>{{ $l->name !== $l->code ? ' ' . $l->name : '' }}</td><td>{{ $l->lot_no ?? '-' }}</td><td>{{ $l->grade ?? '-' }}</td>
                            <td class="text-end">{{ $num($l->system_qty) }}</td>
                            <td class="text-end">@if ($counting)<input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma c-qty" data-decimals="{{ (int) $l->decimals }}" aria-label="นับได้" value="{{ $l->counted_qty === null ? '' : $num($l->counted_qty) }}">@else<span class="c-qty">{{ $l->counted_qty === null ? '-' : $num($l->counted_qty) }}</span>@endif</td>
                            <td>{{ $l->unit }}</td><td class="text-end c-diff"></td>
                            <td>@if ($l->is_extra === 'Y')<span class="badge bg-label-info">พบเพิ่ม</span>@if ($counting) <button type="button" class="btn btn-sm btn-icon btn-label-danger c-del" title="ลบรายการที่พบเพิ่ม"><i class="ti ti-x ti-sm"></i></button>@endif @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center text-muted">ไม่มีสต๊อกในขอบเขตนี้{{ $counting ? ' — ถ้าพบของให้กด "พบของที่ไม่มีในใบ"' : '' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
</div>
@if ($counting)
<div class="modal fade modalHeadDecor" id="extModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title">พบของที่ไม่มีในใบ</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="mb-2"><label class="form-label" for="e_item">สินค้า <span class="text-danger">*</span></label><select id="e_item" class="no-enhance"></select></div>
            <div class="row g-2 mb-2"><div class="col-8"><label class="form-label" for="e_lot">Lot</label><input type="text" id="e_lot" class="form-control" maxlength="50"></div><div class="col-4"><label class="form-label" for="e_grade">เกรด</label><input type="text" id="e_grade" class="form-control" maxlength="20"></div></div>
            <div class="row g-2"><div class="col-8"><label class="form-label" for="e_loc">จุดเก็บ</label><select id="e_loc" class="form-select no-enhance"><option value="">- ไม่ระบุ -</option>@foreach ($locations as $l)<option value="{{ $l[0] }}" @selected((int) $c->location_id === $l[0])>{{ $l[1] }}</option>@endforeach</select></div>
                <div class="col-4"><label class="form-label" for="e_qty">นับได้ <span class="text-danger">*</span></label><input type="text" inputmode="decimal" id="e_qty" class="form-control text-end js-comma" data-decimals="3"></div></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="button" class="btn btn-primary" id="btn_extra_save">เพิ่ม</button></div>
    </div></div>
</div>
@endif
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    var CNT_ID = {{ (int) $c->id }}, cDirty = {};
    function cVal($t) { var $q = $t.find('.c-qty'), v = $.trim($q.is('input') ? $q.val() : $q.text()); return v === '' || v === '-' ? null : +v.replace(/,/g, ''); }
    function cRow($t) {
        var v = cVal($t), d = v === null ? null : +(v - $t.data('sys')).toFixed(3);
        $t.data('diff', d).find('.c-diff').html(d === null ? '' : (d ? '<span class="fw-semibold text-' + (d < 0 ? 'danger' : 'success') + '">' + (d > 0 ? '+' : '') + whNum(d) + '</span>' : '<i class="ti ti-check ti-sm text-success"></i>'));
    }
    function cSum() {
        var n = 0, done = 0, diff = 0; $('#cntLines tr[data-id]').each(function () { n++; var d = $(this).data('diff'); if (d !== null) done++; if (d) diff++; });
        $('#s_sum').html('นับแล้ว <strong>' + done + '</strong> / ' + n + ' รายการ · มีผลต่าง <strong>' + diff + '</strong>');
    }
    function cFilter() {
        var t = $.trim($('#s_find').val()).toLowerCase(), s = $('#s_show').val();
        $('#cntLines tr[data-id]').each(function () { var d = $(this).data('diff'); $(this).toggle((!t || $(this).text().toLowerCase().indexOf(t) >= 0) && (s === 'todo' ? d === null : s === 'diff' ? !!d : true)); });
    }
    $(function () { $('#cntLines tr[data-id]').each(function () { cRow($(this)); }); cSum(); });
    $(document).on('input', '#s_find', cFilter).on('change', '#s_show', cFilter);
@if ($counting)
    $(function () { whItemSelect($('#e_item'), { parent: $('#extModal .modal-content') }); });
    $(document).on('input', 'input.c-qty', function () { var $t = $(this).removeClass('is-invalid').closest('tr'); cDirty[$t.data('id')] = this.value; cRow($t); cSum(); });
    // Enter = ลงช่องถัดไป
    $(document).on('keydown', 'input.c-qty', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); var $a = $('input.c-qty:visible'), $n = $a.eq($a.index(this) + 1); if ($n.length) $n.focus().select(); });
    window.addEventListener('beforeunload', function (e) { if (!$.isEmptyObject(cDirty)) { e.preventDefault(); e.returnValue = ''; } });
    function cPost(url, data, ok) {
        $('#btn_save, #btn_finish, #btn_extra_save, #btn_cancel').prop('disabled', true);
        $.post(url, $.extend({ _token: WH_CSRF, id: CNT_ID }, data), function (r) {
            if (r.status != 200) { if (r.line) $('#cntLines tr[data-id="' + r.line + '"] .c-qty').addClass('is-invalid'); Swal.fire({ icon: 'warning', title: 'ทำรายการไม่ได้', text: r.message }); return; }
            ok(r);
        }, 'json').fail(whError).always(function () { $('#btn_save, #btn_finish, #btn_extra_save, #btn_cancel').prop('disabled', false); });
    }
    // บันทึกเฉพาะช่องที่แก้ — นับหลายคนในใบเดียวกันจึงไม่ทับกัน
    function cSave(then) {
        if ($.isEmptyObject(cDirty)) { then(); return; }
        var sent = cDirty; cDirty = {};
        cPost("{{ route('warehouse.count.save') }}", { lines: JSON.stringify(sent) }, function () { sent = null; then(); });
        $(document).one('ajaxComplete', function () { if (sent) cDirty = $.extend(sent, cDirty); });
    }
    $(document).on('click', '#btn_save', function () { cSave(function () { Swal.fire({ icon: 'success', title: 'บันทึกแล้ว', timer: 1200, showConfirmButton: false }); }); });
    function cFinish(base) {
        cPost("{{ route('warehouse.count.finish') }}", { base: base || '' }, function (r) {
            if (!r.moved) { Swal.fire({ icon: 'success', title: 'สำเร็จ', text: r.message }).then(function () { location.reload(); }); return; }
            Swal.fire({
                icon: 'question', title: 'ยอดในระบบเปลี่ยนระหว่างนับ', width: 640,
                html: '<div class="text-start"><div class="mb-2">' + r.moved.slice(0, 10).map(whEsc).join('<br>') + (r.moved.length > 10 ? '<br>และอีก ' + (r.moved.length - 10) + ' รายการ' : '') + '</div>ตอนนับของรายการเหล่านี้ นับก่อนหรือหลังที่ของเคลื่อนไหว?</div>',
                showDenyButton: true, showCancelButton: true, confirmButtonText: 'นับก่อน (เทียบยอดตอนสร้างใบ)', denyButtonText: 'นับหลัง (เทียบยอดตอนนี้)', cancelButtonText: 'กลับไปตรวจ', denyButtonColor: '#54BAB9'
            }).then(function (x) { if (x.isConfirmed) cFinish('snapshot'); else if (x.isDenied) cFinish('current'); });
        });
    }
    $(document).on('click', '#btn_finish', function () {
        Swal.fire({ icon: 'question', title: 'สรุปผลการนับ?', text: 'ผลต่างจะถูกส่งไปขออนุมัติปรับปรุงยอด และแก้ยอดนับในใบนี้ไม่ได้อีก', showCancelButton: true, confirmButtonText: 'สรุปผล', cancelButtonText: 'ยังก่อน' }).then(function (r) { if (r.isConfirmed) cSave(function () { cFinish(); }); });
    });
    $(document).on('click', '#btn_cancel', function () {
        Swal.fire({ icon: 'warning', title: 'ยกเลิกใบตรวจนับนี้?', text: 'ยอดที่นับไว้จะไม่ถูกนำไปใช้', showCancelButton: true, confirmButtonText: 'ยกเลิกใบ', cancelButtonText: 'ปิด', confirmButtonColor: '#d33' }).then(function (r) { if (r.isConfirmed) cPost("{{ route('warehouse.count.cancel') }}", {}, function () { cDirty = {}; location.reload(); }); });
    });
    $(document).on('click', '#btn_extra', function () { $('#e_item').val(null).trigger('change'); $('#e_lot, #e_grade, #e_qty').val(''); $('#extModal').modal('show'); });
    $(document).on('click', '#btn_extra_save', function () { cSave(function () { cPost("{{ route('warehouse.count.extra') }}", { item_id: $('#e_item').val(), lot_no: $('#e_lot').val(), grade: $('#e_grade').val(), location_id: $('#e_loc').val(), qty: $('#e_qty').val() }, function () { location.reload(); }); }); });
    $(document).on('click', '.c-del', function () { var id = $(this).closest('tr').data('id'); delete cDirty[id]; cSave(function () { cPost("{{ route('warehouse.count.extra-delete') }}", { line: id }, function () { location.reload(); }); }); });
@endif
</script>
@endsection
