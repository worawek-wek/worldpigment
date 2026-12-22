@extends('./layout/main')

{{-- รายงานคลังสินค้า (22/12/2569) — WhReportController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head', ['page' => ['group' => 'รายงาน'] + $page])
    <div class="card">
        <div class="card-header"><div class="row g-2 align-items-end">
            <div class="col-md-4"><label class="form-label" for="r_type">รายงาน</label><select id="r_type" class="form-select">@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t[0] }}</option>@endforeach</select></div>
            <div class="col-md-2" data-f="date"><label class="form-label" for="r_from">จากวันที่</label><input id="r_from" type="text" class="form-control" value="{{ now()->startOfMonth()->format('d/m/Y') }}"></div>
            <div class="col-md-2" data-f="date"><label class="form-label" for="r_to">ถึงวันที่</label><input id="r_to" type="text" class="form-control" value="{{ now()->format('d/m/Y') }}"></div>
            <div class="col-md-2" data-f="days"><label class="form-label" for="r_days">ค้างตั้งแต่</label><select id="r_days" class="form-select"><option value="0">ทั้งหมด</option>@foreach ([30, 60, 90, 180, 365] as $x)<option value="{{ $x }}" @selected($x === 90)>{{ $x }} วัน</option>@endforeach</select></div>
            <div class="col-md-2" data-f="wh"><label class="form-label" for="r_wh">คลัง</label><select id="r_wh" class="form-select"><option value="">ทุกคลัง</option>@foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
            <div class="col-md-2" data-f="type"><label class="form-label" for="r_itype">ประเภทสินค้า</label><select id="r_itype" class="form-select"><option value="">ทุกประเภท</option>@foreach ($itemTypes as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
            <div class="col-md-4" data-f="q"><label class="form-label" for="r_q">ค้นหา</label><input id="r_q" type="text" class="form-control" maxlength="100"></div>
            <div class="col-md text-end">
                <button type="button" class="btn btn-primary" id="r_go"><i class="ti ti-search me-1"></i>แสดง</button>
                <button type="button" class="btn btn-label-success r-file" data-url="{{ route('warehouse.report.excel') }}"><i class="ti ti-file-spreadsheet me-1"></i>Excel</button>
                <button type="button" class="btn btn-label-danger r-file" data-url="{{ route('warehouse.report.pdf') }}" data-tab="1"><i class="ti ti-file-type-pdf me-1"></i>PDF</button>
            </div>
        </div></div>
        <div class="card-body" id="r_result"></div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    var REP = @json(collect($types)->map(fn ($t) => $t[1])), repSeq = 0;
    var REP_Q = { summary: 'รหัส / ชื่อสินค้า', usage: 'เลขที่ใบเบิก / สินค้าที่ผลิต / Lot / วัตถุดิบ', aging: 'รหัส / ชื่อ / Lot', dispatch: 'ลูกค้า / ใบสั่งซื้อ / รหัส / Lot' };
    function repParams() { return { report: $('#r_type').val(), date_from: $('#r_from').val(), date_to: $('#r_to').val(), days: $('#r_days').val(), warehouse_id: $('#r_wh').val(), item_type: $('#r_itype').val(), q: $('#r_q').val() }; }
    function repLoad() {
        var seq = ++repSeq; showTableLoading('#r_result');
        $.get("{{ route('warehouse.report.table') }}", repParams(), function (r) {
            if (seq !== repSeq) return;
            $('#r_result').html(r.status == 200 ? r.data : '<div class="text-center text-danger py-4">' + whEsc(r.message) + '</div>');
        }, 'json').fail(function () { if (seq === repSeq) showTableError('#r_result'); });
    }
    function repType() { var t = $('#r_type').val(); $('[data-f]').each(function () { $(this).toggle(REP[t].indexOf($(this).data('f')) >= 0); }); $('#r_q').val('').attr('placeholder', REP_Q[t]); repLoad(); }
    $(function () { whDate('#r_from'); whDate('#r_to'); repType(); });
    $(document).on('change', '#r_type', repType);
    $(document).on('change', '#r_days, #r_wh, #r_itype', repLoad);
    $(document).on('click', '#r_go', repLoad);
    $(document).on('keydown', '#r_q', function (e) { if (e.key === 'Enter') repLoad(); });
    $(document).on('click', '.r-file', function () { var u = $(this).data('url') + '?' + $.param(repParams()); if ($(this).data('tab')) window.open(u, '_blank'); else location = u; });
</script>
@endsection
