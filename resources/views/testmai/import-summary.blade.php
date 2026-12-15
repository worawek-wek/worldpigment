{{-- สรุปก่อนนำเข้าไฟล์ TestMai — คืนจาก TestMaiController::importPreview() 15/12/2569 --}}
@php
    $changes = count($add) + count($update);
    $show = function ($v) {
        if ($v === null) {
            return '—';
        }
        return is_float($v) ? rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.') : (string) $v;
    };
@endphp

<div class="mb-3 small text-muted">
    ไฟล์ <strong class="text-body">{{ $fileName }}</strong> ·
    อ่านได้ {{ number_format($fileRows) }} แถว · ใช้ได้ {{ number_format($valid) }} ใบ
</div>

<div class="row g-2 mb-3 text-center">
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100 bg-label-success">
            <div class="fs-4 fw-bold">{{ number_format(count($add)) }}</div>
            <div class="small">ใบใหม่ (จะเพิ่ม)</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100 bg-label-warning">
            <div class="fs-4 fw-bold">{{ number_format(count($update)) }}</div>
            <div class="small">ข้อมูลต่าง (จะแก้)</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100">
            <div class="fs-4 fw-bold text-muted">{{ number_format($same) }}</div>
            <div class="small text-muted">เหมือนเดิม (ไม่แตะ)</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100 {{ $errors ? 'bg-label-danger' : '' }}">
            <div class="fs-4 fw-bold">{{ number_format(count($errors)) }}</div>
            <div class="small">แถวที่ใช้ไม่ได้ (ข้าม)</div>
        </div>
    </div>
</div>

@if (!empty($skipped))
    <div class="alert alert-warning py-2 small">
        <i class="ti ti-alert-triangle me-1"></i>
        ไฟล์มีข้อมูลของตารางอื่นด้วย — <strong>ข้าม ไม่นำเข้า</strong>:
        @foreach ($skipped as $t => $c)
            {{ $t }} ({{ number_format($c) }} แถว){{ $loop->last ? '' : ',' }}
        @endforeach
    </div>
@endif
@if ($notInFile > 0)
    <div class="alert alert-info py-2 small">
        <i class="ti ti-info-circle me-1"></i>
        มี {{ number_format($notInFile) }} ใบในระบบที่ไม่มีในไฟล์ — <strong>ไม่ถูกลบ</strong>
    </div>
@endif
@if ($dupInFile > 0)
    <div class="alert alert-warning py-2 small">
        <i class="ti ti-alert-triangle me-1"></i>
        มี TestNo ซ้ำในไฟล์ {{ number_format($dupInFile) }} แถว — ใช้แถวหลังสุด
    </div>
@endif
@if ($changes === 0)
    <div class="alert alert-secondary py-2 small mb-0">
        <i class="ti ti-check me-1"></i> ข้อมูลในไฟล์ตรงกับระบบแล้ว ไม่มีอะไรต้องนำเข้า
    </div>
@endif

@if ($update)
    <h6 class="mt-3 mb-2">ข้อมูลต่าง — จะแก้ ({{ number_format(count($update)) }} ใบ)</h6>
    <div class="table-responsive" style="max-height: 280px">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light sticky-top">
                <tr>
                    <th style="width: 18%">Test No.</th>
                    <th>ช่องที่เปลี่ยน (เดิม → ใหม่)</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_slice($update, 0, $limit) as $u)
                    <tr>
                        <td class="text-nowrap">{{ $u['testno'] }}</td>
                        <td class="small">
                            @foreach ($u['changed'] as $col => $c)
                                <div>
                                    <strong>{{ $col }}</strong>:
                                    <span class="text-muted">{{ \Illuminate\Support\Str::limit($show($c['old']), 40) }}</span>
                                    → {{ \Illuminate\Support\Str::limit($show($c['new']), 40) }}
                                </div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (count($update) > $limit)
        <div class="small text-muted mt-1">แสดง {{ number_format($limit) }} รายการแรก</div>
    @endif
@endif

@if ($add)
    <h6 class="mt-3 mb-2">ใบใหม่ — จะเพิ่ม ({{ number_format(count($add)) }} ใบ)</h6>
    <div class="table-responsive" style="max-height: 240px">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light sticky-top">
                <tr>
                    <th>Test No.</th>
                    <th>วันที่</th>
                    <th>Lot Test</th>
                    <th>ลูกค้า</th>
                    <th>Sample</th>
                    <th class="text-end">TNet</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_slice($add, 0, $limit) as $a)
                    <tr>
                        <td class="text-nowrap">{{ $a['TestNo'] }}</td>
                        <td class="text-nowrap">{{ !empty($a['Tdate']) ? date('d/m/Y', strtotime($a['Tdate'])) : '-' }}</td>
                        <td>{{ $a['Lotno'] ?? '-' }}</td>
                        <td>{{ trim(($a['CCode'] ?? '').' '.($a['CName'] ?? '')) ?: '-' }}</td>
                        <td class="small">{{ \Illuminate\Support\Str::limit($a['TDecs'] ?? '', 40) }}</td>
                        <td class="text-end">{{ $show($a['TNet'] ?? null) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (count($add) > $limit)
        <div class="small text-muted mt-1">แสดง {{ number_format($limit) }} รายการแรก</div>
    @endif
@endif

@if ($errors)
    <h6 class="mt-3 mb-2 text-danger">แถวที่ใช้ไม่ได้ — จะข้าม ({{ number_format(count($errors)) }} แถว)</h6>
    <div class="table-responsive" style="max-height: 180px">
        <table class="table table-sm mb-0">
            <thead class="table-light sticky-top">
                <tr>
                    <th>แถวที่</th>
                    <th>Test No.</th>
                    <th>สาเหตุ</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_slice($errors, 0, $limit) as $e)
                    <tr>
                        <td>{{ $e[0] }}</td>
                        <td>{{ $e[1] ?: '-' }}</td>
                        <td class="text-danger small">{{ $e[2] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
