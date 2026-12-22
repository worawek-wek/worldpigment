@extends('./layout/main')

{{-- สอบถามสต๊อก → ยอดคงเหลือ (22/12/2569) — WhStockReportController::balance --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')

    <div class="card">
        <div class="card-header">
            <div class="row g-2 align-items-center">
                <div class="col-md-3">
                    <select id="b_level" class="form-select" aria-label="ระดับการแสดงยอด">
                        @foreach ($levels as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3"><input id="b_search" type="text" class="form-control" placeholder="รหัส / ชื่อ"></div>
                <div class="col-md-2">
                    <select id="b_type" class="form-select" aria-label="ประเภท">
                        <option value="">ทุกประเภท</option>
                        @foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select id="b_wh" class="form-select" aria-label="คลัง">
                        <option value="">ทุกคลัง</option>
                        @foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-2"><select id="b_loc" class="form-select" aria-label="จุดเก็บ"><option value="">ทุกจุดเก็บ</option></select></div>
                <div class="col-md-3" id="b_show_box">
                    <select id="b_show" class="form-select" aria-label="รายการที่แสดง">
                        <option value="">เฉพาะที่มียอด</option><option value="low">ถึงจุดเตือนของใกล้หมด</option><option value="all">ทั้งหมด รวมที่ไม่มียอด</option>
                    </select>
                </div>
                <div class="col-md text-end"><a class="btn btn-label-success" id="b_excel" href="#"><i class="ti ti-file-spreadsheet me-1"></i>Excel</a></div>
            </div>
        </div>
        <div class="card-body">
            <div id="b_summary" class="mb-2"></div>
            <div class="table-responsive">
                <table id="balTable" class="table table-striped table-hover w-100 text-nowrap">
                    <thead class="table-light"><tr>
                        <th></th><th>รหัส</th><th>ชื่อ</th><th>ประเภท</th><th>คลัง</th><th>จุดเก็บ</th><th>Lot</th><th>เกรด</th><th>วันที่รับ</th>
                        <th class="text-end">คงเหลือ</th><th class="text-end">จอง</th><th class="text-end">พร้อมใช้</th><th>หน่วย</th><th>ถุง + เศษ</th><th class="text-end">จุดเตือน</th><th class="text-end">ต้นทุนเฉลี่ย</th><th class="text-end">มูลค่า</th>
                    </tr></thead>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    var BAL_LOC = @json((object) $locations), balTable;
    function balParams() {
        var level = $('#b_level').val();
        return { level: level, search: $('#b_search').val(), item_type: $('#b_type').val(), warehouse_id: $('#b_wh').val(), location_id: $('#b_loc').val(), show: level === 'item' ? $('#b_show').val() : '' };
    }
    function balColumns() {
        var level = $('#b_level').val();
        balTable.column(4).visible(level !== 'item', false);
        [5, 6, 7, 8].forEach(function (i) { balTable.column(i).visible(level === 'lot', false); });
        [10, 11].forEach(function (i) { balTable.column(i).visible(level === 'item' && !$('#b_wh').val(), false); });
        balTable.column(14).visible(level === 'item', false);
        $('#b_show_box').toggleClass('d-none', level !== 'item');
        $('#b_search').attr('placeholder', level === 'lot' ? 'รหัส / ชื่อ / Lot' : 'รหัส / ชื่อ');
        $(balTable.column(15).header()).text(level === 'lot' ? 'ต้นทุน/หน่วย' : 'ต้นทุนเฉลี่ย');
    }
    $(function () {
        var esc = $.fn.dataTable.render.text();
        balTable = $('#balTable').DataTable({
            processing: true, serverSide: true, searching: false, pageLength: 25, order: [], autoWidth: false,
            ajax: { url: "{{ route('warehouse.stock-balance.datatable') }}", data: function (d) { $.extend(d, balParams()); } },
            columns: [
                { data: 'item_id', orderable: false, render: function (v) { return '<a class="btn btn-sm btn-icon btn-label-info" title="ดู Stock Card" href="{{ route('warehouse.stock-card.index') }}?item=' + v + '"><i class="ti ti-history ti-sm"></i></a>'; } },
                { data: 'code', name: 'code' }, { data: 'name', name: 'name', className: 'text-wrap' }, { data: 'type_label', name: 'item_type' },
                { data: 'wh_code', name: 'wh_code' }, { data: 'loc_code', name: 'loc_code' }, { data: 'lot_no', name: 'lot_no' }, { data: 'grade', name: 'grade' }, { data: 'received_date', name: 'received_date' },
                { data: 'qty', name: 'qty', className: 'text-end fw-semibold', render: function (v, t, r) { return r.is_low ? '<span class="text-danger" title="ถึงจุดเตือนแล้ว"><i class="ti ti-alert-triangle ti-xs me-1"></i>' + v + '</span>' : v; } },
                { data: 'reserved', name: 'reserved', className: 'text-end' }, { data: 'ready', name: 'ready', className: 'text-end' },
                { data: 'unit_name', name: 'unit_name' }, { data: 'bag_text', orderable: false },
                { data: 'min_stock', name: 'min_stock', className: 'text-end' }, { data: 'avg_cost', name: 'avg_cost', className: 'text-end' }, { data: 'amount', name: 'amount', className: 'text-end' }
            ],
            language: { emptyTable: 'ไม่มีสต๊อกตามเงื่อนไขนี้' }
        });
        balColumns();
        balTable.on('xhr.dt', function (e, s, json) {
            if (!json || !json.summary) return;
            $('#b_summary').html('<strong>' + json.summary.items + '</strong> รหัส · น้ำหนักรวม <strong>' + json.summary.kg + '</strong> กก. · มูลค่ารวม <strong>' + json.summary.amount + '</strong> บาท');
        });
    });
    var bTimer = null;
    $(document).on('input', '#b_search', function () { clearTimeout(bTimer); bTimer = setTimeout(function () { balTable.draw(); }, 400); });
    $(document).on('change', '#b_wh', function () {
        balColumns();
        $('#b_loc').html('<option value="">ทุกจุดเก็บ</option>' + (BAL_LOC[this.value] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join(''));
    });
    // เปลี่ยนระดับ = คอลัมน์เปลี่ยน ล้างการเรียงที่ค้างอยู่
    $(document).on('change', '#b_level', function () { balColumns(); balTable.order([]); });
    $(document).on('change', '#b_level, #b_type, #b_wh, #b_loc, #b_show', function () { balTable.draw(); });
    $(document).on('click', '#b_excel', function (e) { e.preventDefault(); window.location = "{{ route('warehouse.stock-balance.excel') }}?" + $.param(balParams()); });
</script>
@endsection
