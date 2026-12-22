@extends('./layout/main')

{{-- ปิดงวดสต๊อก (22/12/2569) — WhPeriodController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    <div class="card"><div class="card-body">
        <div class="table-responsive"><table class="table table-striped text-nowrap align-middle">
            <thead class="table-light"><tr><th class="text-center">จัดการ</th><th>งวด</th><th>สถานะ</th><th class="text-end">มูลค่ายกมา</th><th class="text-end">รับ</th><th class="text-end">จ่าย</th><th class="text-end">มูลค่าคงเหลือ</th><th class="text-center">เอกสาร</th><th>ประวัติ</th></tr></thead>
            <tbody>
                @forelse ($months as $m)
                    <tr>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-label-info p-view" data-p="{{ $m->period }}">ดูยอด</button>
                            <a class="btn btn-sm btn-label-success" href="{{ route('warehouse.period-close.excel', ['period' => $m->period]) }}">Excel</a>
                            @if ($m->can_close)<button type="button" class="btn btn-sm btn-primary p-close" data-p="{{ $m->period }}" data-label="{{ $m->label }}" data-wait="{{ $waitFg[$m->period] ?? 0 }}">ปิดงวด</button>@endif
                            @if ($m->can_reopen && $canReopen)<button type="button" class="btn btn-sm btn-label-danger p-reopen" data-p="{{ $m->period }}" data-label="{{ $m->label }}">เปิดคืน</button>@endif
                        </td>
                        <td class="fw-semibold">{{ $m->label }}</td>
                        <td>@if ($m->closed)<span class="badge bg-label-success"><i class="ti ti-lock ti-xs me-1"></i>ปิดแล้ว</span>@else<span class="badge bg-label-secondary">เปิดอยู่</span>@endif</td>
                        <td class="text-end">{{ number_format($m->open, 2) }}</td><td class="text-end">{{ number_format($m->in, 2) }}</td><td class="text-end">{{ number_format($m->out, 2) }}</td><td class="text-end fw-semibold">{{ number_format($m->close, 2) }}</td><td class="text-center">{{ $m->docs }}</td>
                        <td class="small">@foreach ($m->logs as $l)<div>{{ $l->action === 'close' ? 'ปิด' : 'เปิดคืน' }} {{ \Carbon\Carbon::parse($l->created_at)->format('d/m/Y H:i') }} · {{ $l->created_by_name ?? '-' }}{{ $l->reason ? ' — ' . $l->reason : '' }}</div>@endforeach</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted">ยังไม่มีรายการสต๊อก</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <div class="small text-muted mt-2">ปิดได้ทีละเดือนตามลำดับ ตั้งแต่วันที่ 1 ของเดือนถัดไป · ต้องไม่มีใบขอปรับปรุงยอดรออนุมัติหรือใบตรวจนับค้างในงวดนั้น · เปิดคืนได้เฉพาะงวดล่าสุด โดย admin / ITAdmin</div>
    </div></div>
</div>
<div class="modal fade modalHeadDecor" id="perModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="perTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body" id="perBody"></div>
    </div></div>
</div>
@endsection

@section('script')
@include('warehouse._common-js')
<script>
    $(document).on('click', '.p-view', function () { $.get("{{ route('warehouse.period-close.detail') }}", { period: $(this).data('p') }, function (r) { $('#perTitle').text(r.title); $('#perBody').html(r.data); $('#perModal').modal('show'); }, 'json').fail(whError); });
    function pPost(url, data) {
        $.post(url, $.extend({ _token: WH_CSRF }, data), function (r) {
            if (r.status != 200) { Swal.fire({ icon: 'warning', title: 'ทำรายการไม่ได้', text: r.message }); return; }
            Swal.fire({ icon: 'success', title: 'สำเร็จ', text: r.message }).then(function () { location.reload(); });
        }, 'json').fail(whError);
    }
    $(document).on('click', '.p-close', function () {
        var p = $(this).data('p'), w = +$(this).data('wait');
        Swal.fire({ icon: w ? 'warning' : 'question', title: 'ปิดงวด ' + $(this).data('label') + '?', text: (w ? 'ยังมีสินค้าจากการผลิตของเดือนนี้ที่คลังไม่ได้รับเข้า ' + w + ' รายการ ปิดแล้วจะรับย้อนวันที่ไม่ได้ · ' : '') + 'หลังปิดจะบันทึกหรือยกเลิกเอกสารของเดือนนี้ไม่ได้', showCancelButton: true, confirmButtonText: 'ปิดงวด', cancelButtonText: 'ยังก่อน' })
            .then(function (r) { if (r.isConfirmed) pPost("{{ route('warehouse.period-close.close') }}", { period: p }); });
    });
    $(document).on('click', '.p-reopen', function () {
        var p = $(this).data('p');
        Swal.fire({ icon: 'warning', title: 'เปิดงวด ' + $(this).data('label') + ' คืน?', input: 'text', inputLabel: 'เหตุผล', inputAttributes: { maxlength: 255 }, inputValidator: function (v) { return $.trim(v) ? null : 'กรุณาระบุเหตุผล'; }, showCancelButton: true, confirmButtonText: 'เปิดงวดคืน', cancelButtonText: 'ปิด' })
            .then(function (r) { if (r.isConfirmed) pPost("{{ route('warehouse.period-close.reopen') }}", { period: p, reason: r.value }); });
    });
</script>
@endsection
