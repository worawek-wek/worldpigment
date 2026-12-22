@extends('./layout/main')

{{-- ตรวจนับสต๊อก — รายการใบ (22/12/2569) — WhCountController · ใส่ยอดที่ count/sheet --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    <div class="card">
        <div class="card-header"><div class="row g-2 align-items-center">
            <div class="col-md-4"><input id="c_search" type="text" class="form-control" placeholder="เลขที่ / คลัง / หมายเหตุ"></div>
            <div class="col-md-2"><select id="c_status" class="form-select" aria-label="สถานะ"><option value="">ทุกสถานะ</option>@foreach (\App\Services\WhCount::STATUSES as $k => $st)<option value="{{ $k }}">{{ $st[0] }}</option>@endforeach</select></div>
            <div class="col-md text-end"><button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>สร้างใบตรวจนับ</button></div>
        </div></div>
        <div class="card-body"><div class="table-responsive">
            <table id="cntTable" class="table table-striped table-hover w-100 text-nowrap">
                <thead class="table-light"><tr><th class="text-center">จัดการ</th><th>เลขที่</th><th>วันที่นับ</th><th>ขอบเขต</th><th class="text-center">นับแล้ว</th><th class="text-center">สถานะ</th><th>ใบปรับปรุงยอด</th><th>หมายเหตุ</th><th>ผู้สร้าง</th></tr></thead>
            </table>
        </div></div>
    </div>
</div>
<div class="modal fade modalHeadDecor" id="cntModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>สร้างใบตรวจนับ</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="mb-2"><label class="form-label" for="c_wh">คลัง <span class="text-danger">*</span></label><select id="c_wh" class="form-select"><option value="">- เลือก -</option>@foreach ($warehouses as $id => $t)<option value="{{ $id }}">{{ $t }}</option>@endforeach</select></div>
            <div class="mb-2"><label class="form-label" for="c_loc">จุดเก็บ</label><select id="c_loc" class="form-select"><option value="">ทั้งคลัง</option></select></div>
            <div class="mb-2"><label class="form-label" for="c_type">ประเภทสินค้า</label><select id="c_type" class="form-select"><option value="">ทุกประเภท</option>@foreach ($types as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></div>
            <div class="mb-2"><label class="form-label" for="c_remark">หมายเหตุ</label><input type="text" id="c_remark" class="form-control" maxlength="255"></div>
            <div class="small text-muted">ระบบจะจำยอด ณ ตอนที่กดสร้างไว้เทียบกับยอดที่นับได้ ควรหยุดรับจ่ายของในขอบเขตนี้ระหว่างนับ</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="button" class="btn btn-primary" id="btn_create">สร้างใบ</button></div>
    </div></div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    var cTable, cKey = null, CNT_LOC = @json((object) $locations);
    $(function () {
        cTable = $('#cntTable').DataTable({
            processing: true, serverSide: true, searching: false, lengthChange: false, order: [],
            ajax: { url: "{{ route('warehouse.count.datatable') }}", data: function (d) { d.search = $('#c_search').val(); d.status = $('#c_status').val(); } },
            columns: [
                { data: 'url', orderable: false, className: 'text-center', render: function (v, t, r) { return '<a class="btn btn-sm ' + (r.status === 'counting' ? 'btn-label-primary' : 'btn-label-info') + '" href="' + v + '">' + (r.status === 'counting' ? 'ใส่ยอดนับ' : 'ดูผล') + '</a>'; } },
                { data: 'count_no', name: 'c.count_no' }, { data: 'count_date', name: 'c.count_date' }, { data: 'scope', name: 'w.code' }, { data: 'progress', name: 'counted', className: 'text-center' },
                { data: 'status_label', name: 'c.status', className: 'text-center' }, { data: 'adjust_no', name: 'a.adjust_no', defaultContent: '-' }, { data: 'remark', name: 'c.remark', defaultContent: '-' }, { data: 'created_by_name', name: 'c.created_by_name', defaultContent: '-' }
            ], language: { emptyTable: 'ยังไม่มีใบตรวจนับ' }
        });
    });
    var cTimer = null;
    $(document).on('input', '#c_search', function () { clearTimeout(cTimer); cTimer = setTimeout(function () { cTable.draw(); }, 400); });
    $(document).on('change', '#c_status', function () { cTable.draw(); });
    $(document).on('change', '#c_wh', function () { $('#c_loc').html('<option value="">ทั้งคลัง</option>' + (CNT_LOC[this.value] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join('') + '<option value="0">เฉพาะที่ไม่ระบุจุดเก็บ</option>'); });
    $(document).on('click', '#btn_add', function () { cKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12); $('#c_wh, #c_type, #c_remark').val('').trigger('change'); $('#cntModal').modal('show'); });
    $(document).on('click', '#btn_create', function () {
        var $b = $(this).prop('disabled', true);
        $.post("{{ route('warehouse.count.store') }}", { _token: WH_CSRF, request_key: cKey, warehouse_id: $('#c_wh').val(), location_id: $('#c_loc').val(), item_type: $('#c_type').val(), remark: $('#c_remark').val() }, function (r) {
            if (r.status != 200) { Swal.fire({ icon: 'warning', title: 'สร้างไม่ได้', text: r.message }); return; }
            location.href = r.url;
        }, 'json').fail(whError).always(function () { $b.prop('disabled', false); });
    });
</script>
@endsection
