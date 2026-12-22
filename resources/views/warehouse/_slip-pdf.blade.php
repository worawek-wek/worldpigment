{{-- ใบเบิก / ใบจ่ายสินค้า A4 (22/12/2569) — WhDocController::slip() · ไม่มีต้นทุน --}}
<html lang="th"><head><meta charset="utf-8"><style>
    body { font-size: 12px; }
    h1 { font-size: 20px; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .list th, .list td { border: 1px solid #555; padding: 4px 5px; }
    .list th { background: #eee; }
    .r { text-align: right; } .c { text-align: center; }
    .void { color: #c00; font-size: 16px; font-weight: bold; }
    .sign td { text-align: center; padding-top: 40px; }
</style></head><body>
<table><tr>
    <td><h1>{{ $title }}</h1></td>
    <td class="r">เลขที่ <b>{{ $doc->doc_no }}</b><br>วันที่ {{ \Carbon\Carbon::parse($doc->doc_date)->format('d/m/Y') }}</td>
</tr></table>
@if ($doc->status === \App\Models\WhDoc::VOID)<div class="void">ยกเลิกแล้ว — {{ $doc->void_reason }}</div>@endif
<p>@foreach ($info as $label => $value){{ $label }}: <b>{{ $value ?: '-' }}</b> &nbsp; @endforeach
    @if ($doc->remark)<br>หมายเหตุ: {{ $doc->remark }}@endif</p>
<table class="list">
    <thead><tr><th>#</th><th>รหัส</th><th>ชื่อ</th><th>Lot</th><th>คลัง / จุดเก็บ</th><th>จำนวน</th><th>หน่วย</th><th>ถุง</th></tr></thead>
    <tbody>
        @foreach ($moves as $m)
            <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $m->code }}</td><td>{{ $m->name !== $m->code ? $m->name : '' }}</td><td>{{ $m->lot_no ?? '-' }}{{ $m->grade ? ' (' . $m->grade . ')' : '' }}</td>
                <td>{{ $m->wh_code }}{{ $m->loc_code ? ' / ' . $m->loc_code : '' }}</td><td class="r">{{ \App\Services\WhStock::num(-$m->qty) }}</td><td>{{ $m->unit_name }}</td><td>{{ \App\Services\WhStock::bagText(-$m->qty, $m->bag_weight) }}</td></tr>
        @endforeach
    </tbody>
</table>
<table class="sign"><tr>@foreach ($signs as $s)<td>...........................................<br>{{ $s }}</td>@endforeach</tr></table>
<p style="font-size:10px">บันทึกโดย {{ $doc->created_by_name ?? '-' }} · พิมพ์ {{ now()->format('d/m/Y H:i') }}</p>
</body></html>
