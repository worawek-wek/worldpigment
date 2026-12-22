{{-- ยอดต่อสินค้าของงวด (22/12/2569) — โหลดเข้า #perBody ของ period/index --}}
@php
    $n = fn ($v) => \App\Services\WhStock::num($v);
@endphp
<div class="table-responsive"><table class="table table-sm table-striped text-nowrap">
    <thead class="table-light"><tr><th>รหัส</th><th>ชื่อ</th><th>หน่วย</th>@foreach (['ยกมา', 'รับ', 'จ่าย', 'คงเหลือ'] as $t)<th class="text-end">{{ $t }}</th><th class="text-end">มูลค่า</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($rows as $r)
            <tr><td>{{ $r->code }}</td><td>{{ $r->name !== $r->code ? $r->name : '' }}</td><td>{{ $r->unit }}</td>@foreach (['open', 'in', 'out', 'close'] as $k)<td class="text-end">{{ $n($r->{$k . '_qty'}) }}</td><td class="text-end">{{ number_format($r->{$k . '_amount'}, 2) }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="11" class="text-center text-muted">ไม่มีรายการ</td></tr>
        @endforelse
    </tbody>
    <tfoot><tr class="fw-semibold"><td colspan="3">รวมมูลค่า</td>@foreach (['open', 'in', 'out', 'close'] as $k)<td></td><td class="text-end">{{ number_format($rows->sum($k . '_amount'), 2) }}</td>@endforeach</tr></tfoot>
</table></div>
