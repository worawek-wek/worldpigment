{{-- รายละเอียดใบขอปรับปรุงยอด (22/12/2569) — โหลดเข้า #adjView ของ adjust/index --}}
@php
    [$stText, $stColor] = \App\Services\WhAdjust::STATUSES[$a->status];
@endphp
<div class="mb-3">
    <h5 class="mb-1">{{ $a->adjust_no }} <span class="badge bg-label-{{ $stColor }}">{{ $stText }}</span></h5>
    <div>วันที่ปรับ {{ \Carbon\Carbon::parse($a->adjust_date)->format('d/m/Y') }} · เหตุผล: <strong>{{ $a->reason }}</strong>{{ $a->remark ? ' — ' . $a->remark : '' }}</div>
    <div class="small text-muted">ขอโดย {{ $a->created_by_name ?? '-' }} เมื่อ {{ \Carbon\Carbon::parse($a->created_at)->format('d/m/Y H:i') }}</div>
    @if ($a->decided_at)
        <div class="{{ $a->status === 'rejected' ? 'text-danger' : 'text-success' }}">{{ $stText }}โดย {{ $a->decided_by_name ?? '-' }} เมื่อ {{ \Carbon\Carbon::parse($a->decided_at)->format('d/m/Y H:i') }}{{ $a->decide_remark ? ' — ' . $a->decide_remark : '' }}{{ $docs->isNotEmpty() ? ' · เอกสาร ' . $docs->join(', ') : '' }}</div>
    @endif
</div>
<div class="table-responsive">
    <table class="table table-sm table-striped text-nowrap">
        <thead class="table-light"><tr><th>#</th><th>สินค้า</th><th>Lot</th><th>คลัง / จุดเก็บ</th>@if ($a->status === 'pending')<th class="text-end">ในระบบตอนนี้</th>@endif<th class="text-end">ปรับ</th><th>หน่วย</th><th class="text-end">ต้นทุน/หน่วย</th><th class="text-end">มูลค่า</th></tr></thead>
        <tbody>
            @foreach ($lines as $l)
                <tr>
                    <td>{{ $l->line_no }}</td><td><strong>{{ $l->code }}</strong>{{ $l->name !== $l->code ? ' ' . $l->name : '' }}</td>
                    <td>{{ $l->lot_no ?? '-' }}{{ $l->grade ? ' (' . $l->grade . ')' : '' }}@unless ($l->lot_id) <span class="badge bg-label-info">รายการใหม่</span>@endunless</td>
                    <td>{{ $l->wh }}{{ $l->loc ? ' / ' . $l->loc : '' }}</td>
                    @if ($a->status === 'pending')<td class="text-end">{{ \App\Services\WhStock::num($l->now_qty) }}</td>@endif
                    <td class="text-end fw-semibold {{ $l->qty < 0 ? 'text-danger' : 'text-success' }}">{{ $l->qty > 0 ? '+' : '' }}{{ \App\Services\WhStock::num($l->qty) }}</td><td>{{ $l->unit }}</td>
                    <td class="text-end">{{ number_format($l->unit_cost, 2) }}</td><td class="text-end">{{ number_format($l->qty * $l->unit_cost, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr class="fw-semibold"><td colspan="{{ $a->status === 'pending' ? 8 : 7 }}" class="text-end">มูลค่ารวมที่เปลี่ยน</td><td class="text-end">{{ number_format($lines->sum(fn ($l) => $l->qty * $l->unit_cost), 2) }}</td></tr></tfoot>
    </table>
</div>
@if ($canDecide)
    @if ($own)
        <div class="alert alert-warning mb-0">ใบนี้คุณเป็นผู้ขอ ต้องให้คนอื่นอนุมัติ</div>
    @else
        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-label-danger btn_decide" data-id="{{ $a->id }}" data-no="{{ $a->adjust_no }}" data-action="reject">ไม่อนุมัติ</button>
            <button type="button" class="btn btn-success btn_decide" data-id="{{ $a->id }}" data-no="{{ $a->adjust_no }}" data-action="approve"><i class="ti ti-check me-1"></i>อนุมัติ</button>
        </div>
    @endif
@endif
