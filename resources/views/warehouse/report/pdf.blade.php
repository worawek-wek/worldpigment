{{-- รายงานคลัง A4 แนวนอน (22/12/2569) — คอลัมน์จาก WhReport --}}
<html lang="th"><head><meta charset="utf-8"><style>
    body { font-size: 10px; } h1 { font-size: 16px; margin: 0; } table { width: 100%; border-collapse: collapse; } th, td { border: 1px solid #777; padding: 3px 4px; } th { background: #eee; } .r { text-align: right; } .t td { font-weight: bold; }
</style></head><body>
<h1>{{ $title }}</h1><p>{{ $sub }} · พิมพ์ {{ now()->format('d/m/Y H:i') }}</p>
<table><thead><tr>@foreach ($cols as $c)<th>{{ $c[0] }}</th>@endforeach</tr></thead><tbody>
@forelse ($rows as $r)<tr>@foreach ($cols as $c)<td class="{{ \App\Services\WhReport::isNumber($c[2]) ? 'r' : '' }}">{{ \App\Services\WhReport::show($r->{$c[1]}, $c[2]) }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($cols) }}">ไม่มีข้อมูลตามเงื่อนไข</td></tr>@endforelse
@if ($rows->isNotEmpty())<tr class="t">@foreach ($cols as $c)<td class="{{ \App\Services\WhReport::isNumber($c[2]) ? 'r' : '' }}">{{ isset($total->{$c[1]}) ? \App\Services\WhReport::show($total->{$c[1]}, $c[2]) : '' }}</td>@endforeach</tr>@endif
</tbody></table></body></html>
