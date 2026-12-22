{{-- รายละเอียดเอกสารคลัง ใช้ร่วมหน้ารับ / เบิก / คืน (โหลดเข้า #viewModal ของ _doc-list) — 22/12/2569 --}}
@php($void = $doc->status === \App\Models\WhDoc::VOID)
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h5 class="mb-1">{{ $doc->doc_no }}
            <span class="badge {{ $void ? 'bg-label-danger' : 'bg-label-success' }}">{{ $void ? 'ยกเลิก' : $labels['posted'] }}</span>
        </h5>
        <div>{{ $type }} · {{ $labels['date'] }} {{ \Carbon\Carbon::parse($doc->doc_date)->format('d/m/Y') }}{{ $doc->ref_no ? ' · อ้างอิง ' . $doc->ref_no : '' }}</div>
        @isset($order)<div>ใบสั่งซื้อ: {{ $order->Orderno }} · {{ $order->Custno }} {{ $order->Custname }}{{ $order->DVpoint ? ' · ส่งที่ ' . $order->DVpoint : '' }}</div>@endisset
        @isset($job)<div>งานผลิต: {{ $job->itemno }}{{ $job->lot ? ' · Lot ' . $job->lot : '' }}{{ $job->machine_no ? ' · เครื่อง ' . $job->machine_no : '' }}</div>@endisset
        @if ($doc->remark)<div>หมายเหตุ: {{ $doc->remark }}</div>@endif
        <div class="small text-muted">บันทึกโดย {{ $doc->created_by_name ?? '-' }} เมื่อ {{ $doc->created_at?->format('d/m/Y H:i') }}</div>
        @if ($void)
            <div class="text-danger">ยกเลิกโดย {{ $doc->void_by_name ?? '-' }} เมื่อ {{ \Carbon\Carbon::parse($doc->void_at)->format('d/m/Y H:i') }} — {{ $doc->void_reason }}</div>
        @endif
    </div>
    @unless ($void)
        <div class="d-flex gap-2">
        @isset($printUrl)<a class="btn btn-label-primary" href="{{ $printUrl }}" target="_blank"><i class="ti ti-printer me-1"></i>พิมพ์</a>@endisset
        <button type="button" class="btn btn-label-danger" id="btn_void" data-id="{{ $doc->id }}" data-no="{{ $doc->doc_no }}"><i class="ti ti-ban me-1"></i>ยกเลิกเอกสาร</button>
        </div>
    @endunless
</div>
<div class="table-responsive">
    <table class="table table-sm table-striped text-nowrap">
        <thead class="table-light"><tr>
            <th>#</th><th>รหัส</th><th>ชื่อ</th><th>Lot</th><th>เกรด</th><th>อ้างอิง</th><th>คลัง</th><th>จุดเก็บ</th>@isset($dest)<th>ย้ายไป</th>@endisset<th class="text-end">จำนวน</th><th>หน่วย</th><th>ถุง</th><th class="text-end">ต้นทุน/หน่วย</th><th class="text-end">มูลค่า</th>
        </tr></thead>
        <tbody>
            @foreach ($lines as $l)
                <tr>
                    <td>{{ $l->line_no }}</td><td>{{ $l->code }}</td><td>{{ $l->name }}</td><td>{{ $l->lot_no ?? '-' }}</td><td>{{ $l->grade ?? '-' }}</td><td>{{ $l->ref_no ?? '-' }}</td><td>{{ $l->wh_code }}</td><td>{{ $l->loc_code ?? '-' }}</td>@isset($dest)<td>{{ $dest[$l->id] ?? '-' }}</td>@endisset
                    <td class="text-end">{{ \App\Services\WhStock::num($l->qty) }}</td><td>{{ $l->unit_name }}</td><td>{{ \App\Services\WhStock::bagText($l->qty, $l->bag_weight) ?: '-' }}</td>
                    <td class="text-end">{{ number_format((float) $l->unit_cost, 4) }}</td><td class="text-end">{{ number_format((float) $l->amount, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr class="fw-semibold"><td colspan="{{ isset($dest) ? 13 : 12 }}" class="text-end">รวม</td><td class="text-end">{{ number_format((float) $lines->sum('amount'), 2) }}</td></tr></tfoot>
    </table>
</div>
@isset($moves)
    {{-- เบิก: Lot ที่ระบบตัดจริง (FIFO) --}}
    <h6 class="mt-3 mb-2">Lot ที่ตัดจริง</h6>
    <div class="table-responsive">
        <table class="table table-sm table-striped text-nowrap">
            <thead class="table-light"><tr><th>#</th><th>รหัส</th><th>Lot</th><th>เกรด</th><th>วันที่รับเข้า</th><th>คลัง</th><th>จุดเก็บ</th><th class="text-end">จำนวน</th><th>ถุง</th><th class="text-end">ต้นทุน/หน่วย</th></tr></thead>
            <tbody>
                @foreach ($moves as $m)
                    <tr><td>{{ $m->line_no }}</td><td>{{ $m->code }}</td><td>{{ $m->lot_no ?? '-' }}</td><td>{{ $m->grade ?? '-' }}</td><td>{{ \Carbon\Carbon::parse($m->received_date)->format('d/m/Y') }}</td><td>{{ $m->wh_code }}</td><td>{{ $m->loc_code ?? '-' }}</td>
                        <td class="text-end">{{ \App\Services\WhStock::num(-$m->qty) }}</td><td>{{ \App\Services\WhStock::bagText(-$m->qty, $m->bag_weight) ?: '-' }}</td><td class="text-end">{{ number_format((float) $m->unit_cost, 4) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endisset
@if (isset($orderFields) && $orderFields->contains(fn ($x) => (bool) $x->missing))
    {{-- คำแนะนำให้คนดูแล Order กรอกเอง — ระบบคลังไม่เขียนลงใบสั่งซื้อ --}}
    <div class="alert alert-warning mt-3 mb-0">
        <div class="fw-semibold mb-1">ยังไม่ได้กรอกในหน้า Order ({{ $order->Orderno ?? $doc->orderno }})</div>
        <div>เลขที่ใบส่งที่แนะนำ: <strong>{{ $doc->ref_no ?: 'ใบจ่ายนี้ไม่ได้ระบุ' }}</strong> · จ่ายออกจากคลังวันที่ {{ \Carbon\Carbon::parse($doc->doc_date)->format('d/m/Y') }} (วันที่ลูกค้าได้รับอาจเป็นคนละวัน)</div>
        <table class="table table-sm mt-2 mb-0">
            <thead><tr><th>รายการในใบสั่งซื้อ</th><th>Lot</th><th>เลขที่ใบส่ง</th><th>วันที่ลูกค้าได้รับ</th></tr></thead>
            <tbody>
                @foreach ($orderFields->filter(fn ($x) => (bool) $x->missing) as $x)
                    <tr><td>{{ $x->Itemno }}</td><td>{{ $x->Lotno ?: '-' }}</td><td>{{ trim((string) $x->outno) ?: 'ยังไม่กรอก' }}</td><td>{{ $x->DVDate ? \Carbon\Carbon::parse($x->DVDate)->format('d/m/Y') : 'ยังไม่กรอก' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
