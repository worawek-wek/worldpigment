{{-- ตารางรายงานคลัง (22/12/2569) — คอลัมน์จาก WhReport --}}
<div class="mb-2"><strong>{{ $title }}</strong> <span class="text-muted">{{ $sub }} · {{ number_format($rows->count()) }} แถว{{ $rows->count() > $max ? ' (แสดง ' . number_format($max) . ' แถวแรก ดูครบได้ที่ Excel)' : '' }}</span></div>
<div class="table-responsive" style="max-height: 70vh"><table class="table table-sm table-striped text-nowrap">
    <thead class="table-light" style="position: sticky; top: 0; z-index: 1"><tr>@foreach ($cols as $c)<th class="{{ \App\Services\WhReport::isNumber($c[2]) ? 'text-end' : '' }}">{{ $c[0] }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($rows->take($max) as $r)
            <tr>@foreach ($cols as $c)<td class="{{ \App\Services\WhReport::isNumber($c[2]) ? 'text-end' : '' }}">{{ \App\Services\WhReport::show($r->{$c[1]}, $c[2]) }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($cols) }}" class="text-center text-muted">ไม่มีข้อมูลตามเงื่อนไข</td></tr>
        @endforelse
    </tbody>
    @if ($rows->isNotEmpty())<tfoot><tr class="fw-semibold">@foreach ($cols as $c)<td class="{{ \App\Services\WhReport::isNumber($c[2]) ? 'text-end' : '' }}">{{ isset($total->{$c[1]}) ? \App\Services\WhReport::show($total->{$c[1]}, $c[2]) : '' }}</td>@endforeach</tr></tfoot>@endif
</table></div>
