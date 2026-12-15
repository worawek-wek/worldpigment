{{-- สรุปก่อนนำเข้าไฟล์ราคาทุน — คืนจาก PdPriceController::importPreview() 15/12/2569 --}}
@php
    $money = function ($v) {
        if ($v === null || $v === '') {
            return '-';
        }
        return preg_replace('/(\.\d\d)0{1,2}$/', '$1', number_format((float) $v, 4));
    };
    $changes = count($add) + count($update);
@endphp

<div class="mb-3 small text-muted">
    ไฟล์ <strong class="text-body">{{ $fileName }}</strong> · รูปแบบ {{ $format }} ·
    อ่านได้ {{ number_format($fileRows) }} แถว · ใช้ได้ {{ number_format($valid) }} รหัส
</div>

<div class="row g-2 mb-3 text-center">
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100 bg-label-success">
            <div class="fs-4 fw-bold">{{ number_format(count($add)) }}</div>
            <div class="small">รหัสใหม่ (จะเพิ่ม)</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100 bg-label-warning">
            <div class="fs-4 fw-bold">{{ number_format(count($update)) }}</div>
            <div class="small">ราคาต่าง (จะแก้)</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100">
            <div class="fs-4 fw-bold text-muted">{{ number_format($same) }}</div>
            <div class="small text-muted">ราคาเท่าเดิม (ไม่แตะ)</div>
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
        มี {{ number_format($notInFile) }} รหัสในระบบที่ไม่มีในไฟล์ — <strong>ไม่ถูกลบ</strong> ยังใช้ราคาเดิม
    </div>
@endif
@if ($dupInFile > 0)
    <div class="alert alert-warning py-2 small">
        <i class="ti ti-alert-triangle me-1"></i>
        มีรหัสซ้ำในไฟล์ {{ number_format($dupInFile) }} แถว — ใช้ราคาของแถวหลังสุด
    </div>
@endif
@if ($changes === 0)
    <div class="alert alert-secondary py-2 small mb-0">
        <i class="ti ti-check me-1"></i> ข้อมูลในไฟล์ตรงกับระบบแล้ว ไม่มีอะไรต้องนำเข้า
    </div>
@endif

@if ($update)
    <h6 class="mt-3 mb-2">ราคาต่าง — จะแก้ ({{ number_format(count($update)) }} รหัส)</h6>
    <div class="table-responsive" style="max-height: 260px">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light sticky-top">
                <tr>
                    <th>รหัสสินค้า</th>
                    <th class="text-end">ราคาเดิม</th>
                    <th class="text-end">ราคาใหม่</th>
                    <th class="text-end">เปลี่ยน</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_slice($update, 0, $limit) as $u)
                    @php
                        $pct = ($u['old'] ?? 0) > 0 ? ($u['new'] - $u['old']) / $u['old'] * 100 : null;
                    @endphp
                    <tr>
                        <td>{{ $u['code'] }}</td>
                        <td class="text-end text-muted">{{ $money($u['old']) }}</td>
                        <td class="text-end fw-semibold">{{ $money($u['new']) }}</td>
                        <td class="text-end {{ $pct !== null && abs($pct) >= 20 ? 'text-danger fw-bold' : '' }}">
                            {{ $pct === null ? '-' : ($pct > 0 ? '+' : '') . number_format($pct, 1) . '%' }}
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
    <h6 class="mt-3 mb-2">รหัสใหม่ — จะเพิ่ม ({{ number_format(count($add)) }} รหัส)</h6>
    <div class="table-responsive" style="max-height: 220px">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light sticky-top">
                <tr>
                    <th>รหัสสินค้า</th>
                    <th class="text-end">ราคาทุน</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_slice($add, 0, $limit) as $a)
                    <tr>
                        <td>{{ $a['code'] }}</td>
                        <td class="text-end">{{ $money($a['new']) }}</td>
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
                    <th>บรรทัด</th>
                    <th>ข้อมูล</th>
                    <th>สาเหตุ</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_slice($errors, 0, $limit) as $e)
                    <tr>
                        <td>{{ $e[0] }}</td>
                        <td class="text-muted small">{{ $e[1] }}</td>
                        <td class="text-danger small">{{ $e[2] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
