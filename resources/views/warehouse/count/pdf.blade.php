{{-- ใบตรวจนับ A4 (22/12/2569) — ไม่พิมพ์ยอดในระบบ --}}
<html lang="th"><head><meta charset="utf-8"><style>
    body { font-size: 11px; } h1 { font-size: 18px; margin: 0; } table { width: 100%; border-collapse: collapse; }
    .list th, .list td { border: 1px solid #555; padding: 5px 4px; } .list th { background: #eee; } .r { text-align: right; } .c { text-align: center; } .sign td { text-align: center; padding-top: 36px; }
</style></head><body>
<table><tr><td><h1>ใบตรวจนับสต๊อก</h1></td><td class="r">เลขที่ <b>{{ $c->count_no }}</b><br>วันที่ {{ \Carbon\Carbon::parse($c->count_date)->format('d/m/Y') }}</td></tr></table>
<p>ขอบเขต: <b>{{ $scope }}</b>{{ $c->remark ? ' · ' . $c->remark : '' }} · {{ $lines->count() }} รายการ</p>
<table class="list">
    <thead><tr><th style="width:5%">#</th><th style="width:12%">จุดเก็บ</th><th style="width:16%">รหัส</th><th style="width:23%">ชื่อ</th><th style="width:14%">Lot</th><th style="width:7%">เกรด</th><th style="width:15%">นับได้</th><th style="width:8%">หน่วย</th></tr></thead>
    <tbody>
        @foreach ($lines as $l)<tr><td class="c">{{ $loop->iteration }}</td><td>{{ $l->loc ?? '-' }}</td><td>{{ $l->code }}</td><td>{{ $l->name !== $l->code ? $l->name : '' }}</td><td>{{ $l->lot_no ?? '-' }}</td><td>{{ $l->grade ?? '' }}</td><td></td><td>{{ $l->unit }}</td></tr>@endforeach
        @for ($i = 0; $i < 5; $i++)<tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>@endfor
    </tbody>
</table>
<p>5 แถวท้ายสำหรับของที่พบแต่ไม่มีในใบ</p>
<table class="sign"><tr><td>...........................................<br>ผู้นับ</td><td>...........................................<br>ผู้ตรวจ</td></tr></table>
</body></html>
