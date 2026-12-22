@extends('./layout/main')

{{-- สอบถามสต๊อก → ติดตาม Lot (22/12/2569) — WhReportController::trace() --}}
@php
    $n = fn ($v) => \App\Services\WhStock::num($v);
    $dt = fn ($v) => date('d/m/Y', strtotime($v));
    $link = fn ($item, $lot) => route('warehouse.lot-trace.index', ['q' => $lot, 'item' => $item]);
@endphp
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')
    <div class="card mb-4"><div class="card-body">
        <form method="get" class="row g-2">
            <div class="col-md-5"><input type="text" name="q" class="form-control" maxlength="50" value="{{ $q }}" placeholder="Lot หรือรหัสสินค้า" aria-label="Lot หรือรหัสสินค้า" autofocus></div>
            <div class="col-md-2"><button class="btn btn-primary w-100"><i class="ti ti-search me-1"></i>ค้นหา</button></div>
        </form>
    </div></div>

    @if ($d)
        @php
            $u = $d['item']->unit;
            $sumIn = $d['in']->sum('qty');
            $sumUsed = $d['used']->sum('qty');
            $sumShip = $d['shipped']->sum('qty');
        @endphp
        <div class="card mb-4"><div class="card-body">
            <h4 class="mb-1">Lot {{ $d['lotNo'] }}</h4>
            <div class="mb-3">{{ $d['item']->code }}{{ $d['item']->name !== $d['item']->code ? ' ' . $d['item']->name : '' }}</div>
            <div class="row g-3">
                @foreach (['รับเข้า' => $sumIn, 'ใช้ผลิต' => $sumUsed, 'ส่งลูกค้า' => $sumShip, 'ปรับลด' => $d['lost'], 'คงเหลือ' => $d['stock']->sum('qty')] as $t => $v)
                    @continue($t === 'ปรับลด' && !$v)
                    <div class="col-md-2 col-4"><div class="text-muted small">{{ $t }}</div><div class="fs-5 fw-semibold">{{ $n($v) }}</div><div class="small text-muted">{{ $u }}</div></div>
                @endforeach
            </div>
        </div></div>

        <div class="card mb-4"><h5 class="card-header">ที่มา</h5><div class="card-body table-responsive">
            <table class="table table-sm text-nowrap"><thead class="table-light"><tr><th>วันที่</th><th>เลขที่</th><th>ประเภท</th><th>อ้างอิง</th><th>เกรด</th><th class="text-end">จำนวน</th></tr></thead>
                <tbody>@foreach ($d['in'] as $r)<tr><td>{{ $dt($r->doc_date) }}</td><td>{{ $r->doc_no }}</td><td>{{ $r->type }}</td><td>{{ $r->ref_no ?? '-' }}</td><td>{{ $r->grade ?? '-' }}</td><td class="text-end">{{ $n($r->qty) }}</td></tr>@endforeach</tbody></table>
            @foreach ($d['made'] as $m)
                <div class="mt-3 mb-1"><strong>ผลิตจากงาน {{ $m->job ? \App\Services\WhProductionJob::label($m->job) : '-' }}</strong></div>
                <table class="table table-sm text-nowrap"><thead class="table-light"><tr><th>วัตถุดิบที่ใช้</th><th>ชื่อ</th><th>Lot</th><th class="text-end">ใช้จริง</th><th>หน่วย</th></tr></thead>
                    <tbody>@forelse ($m->materials as $x)<tr><td>{{ $x->code }}</td><td>{{ $x->name !== $x->code ? $x->name : '' }}</td><td>@if ($x->lot_no !== null)<a href="{{ $link($x->item_id, $x->lot_no) }}">{{ $x->lot_no }}</a>@else - @endif</td><td class="text-end">{{ $n($x->remain) }}</td><td>{{ $x->unit_name }}</td></tr>@empty<tr><td colspan="5" class="text-muted">งานนี้ยังไม่มีการเบิกวัตถุดิบผ่านระบบคลัง</td></tr>@endforelse</tbody></table>
            @endforeach
        </div></div>

        @if ($d['used']->isNotEmpty())
        <div class="card mb-4"><h5 class="card-header">ใช้ในงานผลิต</h5><div class="card-body table-responsive">
            <table class="table table-sm"><thead class="table-light"><tr><th>งาน</th><th>เบิกครั้งแรก</th><th class="text-end">ใช้จริง</th><th>สินค้าที่ได้</th><th>ส่งให้</th></tr></thead>
                <tbody>@foreach ($d['used'] as $r)<tr><td>{{ $r->job ? \App\Services\WhProductionJob::label($r->job) : '-' }}</td><td>{{ $dt($r->first) }}</td><td class="text-end">{{ $n($r->qty) }}</td>
                    <td>@forelse ($r->outputs as $o)<div>{{ $o->code }} @if ($o->lot_no !== null)<a href="{{ $link($o->item_id, $o->lot_no) }}">Lot {{ $o->lot_no }}</a>@endif ({{ $n($o->qty) }})</div>@empty<span class="text-muted">ยังไม่รับเข้าคลัง</span>@endforelse</td>
                    <td>{{ $r->outputs->flatMap(fn ($o) => $o->cust)->unique()->join(', ') ?: '-' }}</td></tr>@endforeach</tbody></table>
        </div></div>
        @endif

        @if ($d['shipped']->isNotEmpty())
        <div class="card mb-4"><h5 class="card-header">ส่งลูกค้า</h5><div class="card-body table-responsive">
            <table class="table table-sm text-nowrap"><thead class="table-light"><tr><th>วันที่</th><th>เลขที่จ่าย</th><th>ใบสั่งซื้อ</th><th>ลูกค้า</th><th>ใบส่ง</th><th class="text-end">จำนวน</th></tr></thead>
                <tbody>@foreach ($d['shipped'] as $r)<tr><td>{{ $dt($r->doc_date) }}</td><td>{{ $r->doc_no }}</td><td>{{ $r->orderno }}</td><td>{{ $r->custno }} {{ $r->cust }}</td><td>{{ $r->ref_no ?? '-' }}</td><td class="text-end">{{ $n($r->qty) }}</td></tr>@endforeach</tbody></table>
        </div></div>
        @endif

        <div class="card mb-4"><h5 class="card-header">คงเหลืออยู่ที่</h5><div class="card-body table-responsive">
            <table class="table table-sm"><thead class="table-light"><tr><th>คลัง</th><th>จุดเก็บ</th><th>เกรด</th><th class="text-end">จำนวน</th></tr></thead>
                <tbody>@forelse ($d['stock'] as $r)<tr><td>{{ $r->wh }}</td><td>{{ $r->loc ?? '-' }}</td><td>{{ $r->grade ?? '-' }}</td><td class="text-end">{{ $n($r->qty) }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted">หมดแล้ว</td></tr>@endforelse</tbody></table>
            @if ($d['reserved']->isNotEmpty())<div class="mt-2">จองไว้: {{ $d['reserved']->map(fn ($v, $o) => $o . ' (' . $n($v) . ')')->join(', ') }}</div>@endif
        </div></div>
    @elseif ($picked)
        <div class="alert alert-warning">ไม่พบ Lot นี้</div>
    @endif

    @if ($q !== '' && !$d)
        <div class="card"><div class="card-body table-responsive">
            <table class="table table-sm table-hover"><thead class="table-light"><tr><th>Lot</th><th>สินค้า</th><th>รับครั้งแรก</th><th class="text-end">คงเหลือ</th><th>หน่วย</th></tr></thead>
                <tbody>@forelse ($found->take(100) as $r)<tr><td><a href="{{ $link($r->item_id, $r->lot_no) }}">{{ $r->lot_no }}</a></td><td><strong>{{ $r->code }}</strong>{{ $r->name !== $r->code ? ' ' . $r->name : '' }}</td><td>{{ $dt($r->received) }}</td><td class="text-end">{{ $n($r->qty) }}</td><td>{{ $r->unit }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">ไม่พบ Lot หรือรหัสสินค้าที่มี Lot ในคลัง</td></tr>@endforelse</tbody></table>
            @if ($found->count() > 100)<div class="small text-muted">แสดง 100 รายการแรก พิมพ์ให้ละเอียดขึ้นเพื่อให้แคบลง</div>@endif
        </div></div>
    @endif
</div>
@endsection
