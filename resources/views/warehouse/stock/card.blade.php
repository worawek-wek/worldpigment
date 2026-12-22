@extends('./layout/main')

{{-- สอบถามสต๊อก → ความเคลื่อนไหวสินค้า (Stock Card) (22/12/2569) — WhStockReportController::card --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')

    <div class="card">
        <div class="card-header">
            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="c_item">สินค้า</label>
                    <select id="c_item" class="no-enhance">
                        @if ($item)<option value="{{ $item->id }}" selected>{{ $item->code }}{{ $item->name !== $item->code ? ' - ' . $item->name : '' }}</option>@endif
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="c_wh">คลัง</label>
                    <select id="c_wh" class="form-select">
                        <option value="">ทุกคลัง</option>
                        @foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label" for="c_lot">Lot</label><input id="c_lot" type="text" class="form-control" maxlength="50"></div>
                <div class="col-md-2"><label class="form-label" for="c_from">จากวันที่</label><input id="c_from" type="text" class="form-control" value="{{ now()->subMonths(3)->startOfMonth()->format('d/m/Y') }}"></div>
                <div class="col-md-2"><label class="form-label" for="c_to">ถึงวันที่</label><input id="c_to" type="text" class="form-control" value="{{ now()->format('d/m/Y') }}"></div>
                <div class="col-12 text-end">
                    <button type="button" class="btn btn-primary" id="c_go"><i class="ti ti-search me-1"></i>แสดง</button>
                    <button type="button" class="btn btn-label-success" id="c_excel"><i class="ti ti-file-spreadsheet me-1"></i>Excel</button>
                </div>
            </div>
        </div>
        <div class="card-body" id="c_result"><div class="text-center text-muted py-4">เลือกสินค้าเพื่อดูความเคลื่อนไหว</div></div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    function cardParams() { return { item_id: $('#c_item').val(), warehouse_id: $('#c_wh').val(), lot_no: $('#c_lot').val(), date_from: $('#c_from').val(), date_to: $('#c_to').val() }; }
    var cardSeq = 0;
    function cardLoad() {
        var seq = ++cardSeq;
        showTableLoading('#c_result');
        $.get("{{ route('warehouse.stock-card.table') }}", cardParams(), function (res) {
            if (seq !== cardSeq) return;
            $('#c_result').html(res.status == 200 ? res.data : '<div class="text-center text-danger py-4">' + whEsc(res.message) + '</div>');
        }, 'json').fail(function () { if (seq === cardSeq) showTableError('#c_result'); });
    }
    $(function () {
        whItemSelect($('#c_item'), { all: true });
        whDate('#c_from'); whDate('#c_to');
        if ($('#c_item').val()) cardLoad();
    });
    $(document).on('select2:select', '#c_item', cardLoad);
    $(document).on('click', '#c_go', cardLoad);
    $(document).on('change', '#c_wh', function () { if ($('#c_item').val()) cardLoad(); });
    $(document).on('keydown', '#c_lot', function (e) { if (e.key === 'Enter') cardLoad(); });
    $(document).on('click', '#c_excel', function () {
        if (!$('#c_item').val()) { Swal.fire({ icon: 'warning', title: 'กรุณาเลือกสินค้า' }); return; }
        window.location = "{{ route('warehouse.stock-card.excel') }}?" + $.param(cardParams());
    });
</script>
@endsection
