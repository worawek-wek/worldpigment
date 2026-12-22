@extends('./layout/main')

{{-- ภาพรวมคลังสินค้า (22/12/2569) — WhReportController::dashboard() --}}
@php
    $total = $value->sum('amount');
    $old = $value->sum('old');
    $todo = collect($tasks)->where('n', '>', 0);
@endphp
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head', ['page' => ['group' => 'ภาพรวม'] + $page])
    <div class="row g-4 mb-4">
        <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><div class="text-muted">มูลค่าสต๊อก</div><h4 class="mb-0">{{ number_format($total, 2) }}</h4><div class="small text-muted">บาท</div></div></div></div>
        <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><div class="text-muted">สินค้าที่มียอด</div><h4 class="mb-0">{{ number_format($items) }}</h4><div class="small text-muted">รหัส</div></div></div></div>
        <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><div class="text-muted">ถึงจุดเตือน</div><h4 class="mb-0 {{ $lowCount ? 'text-danger' : '' }}">{{ number_format($lowCount) }}</h4><div class="small text-muted">รหัส</div></div></div></div>
        <div class="col-md-3 col-6"><div class="card h-100"><div class="card-body"><div class="text-muted">ค้างเกิน 180 วัน</div><h4 class="mb-0">{{ number_format($old, 2) }}</h4><div class="small text-muted">บาท{{ $total > 0 ? ' · ' . number_format($old / $total * 100, 1) . '% ของมูลค่าสต๊อก' : '' }}</div></div></div></div>
    </div>
    <div class="row g-4">
        <div class="col-lg-6"><div class="card h-100"><h5 class="card-header">งานที่รอทำ</h5><div class="card-body">
            @forelse ($todo as $t)
                <div class="d-flex justify-content-between align-items-center border-bottom py-2"><span>{{ $t->text }}</span><span><strong>{{ number_format($t->n) }}</strong> {{ $t->unit }}@if ($t->url) <a class="btn btn-sm btn-label-primary ms-2" href="{{ $t->url }}">เปิด</a>@endif</span></div>
            @empty
                <div class="text-muted">ไม่มีงานค้าง</div>
            @endforelse
        </div></div></div>
        <div class="col-lg-6"><div class="card h-100"><h5 class="card-header">มูลค่าแยกตามคลัง</h5><div class="card-body table-responsive"><table class="table table-sm">
            <thead class="table-light"><tr><th>คลัง</th><th class="text-end">รหัส</th><th class="text-end">มูลค่า (บาท)</th></tr></thead>
            <tbody>@forelse ($value as $v)<tr><td>{{ $v->code }} {{ $v->name }}</td><td class="text-end">{{ number_format($v->items) }}</td><td class="text-end">{{ number_format($v->amount, 2) }}</td></tr>@empty<tr><td colspan="3" class="text-center text-muted">ยังไม่มีสต๊อก</td></tr>@endforelse</tbody>
        </table></div></div></div>
        <div class="col-lg-6"><div class="card h-100"><h5 class="card-header">สินค้าถึงจุดเตือน{{ $lowCount > 10 ? ' (10 รหัสแรกจาก ' . number_format($lowCount) . ')' : '' }}</h5><div class="card-body table-responsive"><table class="table table-sm">
            <thead class="table-light"><tr><th>สินค้า</th><th class="text-end">คงเหลือ</th><th class="text-end">จุดเตือน</th><th>หน่วย</th></tr></thead>
            <tbody>@forelse ($low as $l)<tr><td><strong>{{ $l->code }}</strong>{{ $l->name !== $l->code ? ' ' . $l->name : '' }}</td><td class="text-end text-danger">{{ \App\Services\WhStock::num($l->qty) }}</td><td class="text-end">{{ \App\Services\WhStock::num($l->min_stock) }}</td><td>{{ $l->unit }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted">ไม่มี (ตั้งจุดเตือนได้ที่ทะเบียนสินค้า)</td></tr>@endforelse</tbody>
        </table></div></div></div>
        <div class="col-lg-6"><div class="card h-100"><h5 class="card-header">มูลค่ารับ / จ่าย 6 เดือนล่าสุด</h5><div class="card-body table-responsive"><table class="table table-sm text-nowrap">
            <thead class="table-light"><tr><th>เดือน</th><th class="text-end">รับ</th><th class="text-end">จ่าย</th><th class="text-end">คงเหลือ</th></tr></thead>
            <tbody>@forelse ($months as $m)<tr><td>{{ $m->label }}@if ($m->closed) <i class="ti ti-lock ti-xs text-muted" title="ปิดงวดแล้ว"></i>@endif</td><td class="text-end">{{ number_format($m->in, 2) }}</td><td class="text-end">{{ number_format($m->out, 2) }}</td><td class="text-end">{{ number_format($m->close, 2) }}</td></tr>@empty<tr><td colspan="4" class="text-center text-muted">ยังไม่มีรายการ</td></tr>@endforelse</tbody>
        </table></div></div></div>
        <div class="col-12"><div class="card"><h5 class="card-header">เอกสารล่าสุด</h5><div class="card-body table-responsive"><table class="table table-sm text-nowrap">
            <thead class="table-light"><tr><th>เลขที่</th><th>วันที่</th><th>ประเภท</th><th>อ้างอิง</th><th>ผู้บันทึก</th></tr></thead>
            <tbody>@forelse ($docs as $x)<tr><td>{{ $x->doc_no }}@if ($x->status === 'void') <span class="badge bg-label-danger">ยกเลิก</span>@endif</td><td>{{ date('d/m/Y', strtotime($x->doc_date)) }}</td><td>{{ $x->type }}</td><td>{{ implode(' · ', array_filter([$x->orderno, $x->ref_no])) ?: '-' }}</td><td>{{ $x->created_by_name ?? '-' }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">ยังไม่มีเอกสาร</td></tr>@endforelse</tbody>
        </table></div></div></div>
    </div>
</div>
@endsection
