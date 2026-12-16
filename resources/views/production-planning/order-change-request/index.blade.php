@extends('./layout/main')

@php
    use Illuminate\Support\Carbon;
    // ตัดเลขทศนิยมส่วนเกิน (เก็บได้สูงสุด 6 ตำแหน่ง) ให้อ่านง่าย
    $fmtNum = function ($v) {
        if ($v === null || $v === '') return ''; // ช่องว่างแทน "-" (16/12/2569)
        return rtrim(rtrim(number_format((float) $v, 6, '.', ','), '0'), '.');
    };
    // แสดงวันที่แบบ d/m/Y (รับค่า Y-m-d หรือ datetime) — ค่าว่าง/parse ไม่ได้ → '-'
    $fmtDate = function ($d) {
        if (!$d) return '-';
        try { return Carbon::parse($d)->format('d/m/Y'); } catch (\Exception $e) { return '-'; }
    };
    // คีย์สำหรับ sort วันที่ (Y-m-d) ใส่ใน data-order เพื่อให้ DataTables เรียงตามค่าจริง ไม่ใช่ข้อความ d/m/Y
    $sortDate = function ($d) {
        if (!$d) return '';
        try { return Carbon::parse($d)->format('Y-m-d'); } catch (\Exception $e) { return ''; }
    };
@endphp

@section('content')
    <div class="container-xxl flex-grow-1 container-p-y">
        <div class="row mb-4">

            <div class="col-12">
                <div class="card">
                    <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <div>
                            <h3 class="mb-1">
                                <i class="ti ti-file-text text-primary"></i>
                                ใบขอเปลี่ยนแปลงคำสั่งซื้อภายใน
                            </h3>
                            <p class="text-muted mb-0">
                                ดึงข้อมูล Order ที่ปิดจบงานในช่วงที่เลือก หรือ มีการเปลี่ยนวันกำหนดทบทวน (senddate) ในช่วงที่เลือก (แม้ยังไม่ปิดจบงาน) แล้วออกเป็น PDF
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter -->
            <div class="col-12 mt-4">
                <div class="card">
                    <div class="card-header">
                        {{-- แถบหัว: ปุ่มพับ/กางตัวกรอง + ล้างตัวกรอง (ค่าเริ่มต้นคือ "ซ่อนไว้") — ปุ่มพิมพ์ PDF ย้ายมาอยู่ข้างแถบ ให้กดได้ตอนพับ (07/11/2569) --}}
                        <div class="d-flex align-items-center gap-2">
                            <div class="flex-grow-1">
                                @include('production-planning.partials.filter-toggle', ['box' => 'plFilterBox'])
                            </div>
                            <a href="{{ route('production.orderchange.pdf', ['date_from' => $date_from, 'date_to' => $date_to, 'keyword' => $keyword]) }}"
                               target="_blank"
                               class="btn btn-danger btn-sm {{ $rows->isEmpty() ? 'disabled' : '' }}">
                                <i class="ti ti-file-type-pdf me-1"></i> พิมพ์ PDF
                            </a>
                        </div>
                        <div class="collapse" id="plFilterBox">
                        <form method="GET" action="{{ route('production.orderchange.index') }}" id="filterForm" class="pt-3">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label" for="keyword">ค้นหา</label>
                                    <input type="text" class="form-control" id="keyword" name="keyword" data-fl-label="ค้นหา"
                                           value="{{ $keyword }}"
                                           placeholder="เลขที่ใบทบทวน / รหัสสินค้า / ชื่อลูกค้า">
                                </div>
                                {{-- ค่าเริ่มต้นของช่วงวันที่ = วันนี้ (controller) → ไม่นับเป็นการกรอง --}}
                                <div class="col-md-3">
                                    <label class="form-label" for="date_from">วันที่ปิดจบงาน (จาก)</label>
                                    <input type="text" class="form-control flatpickr-date" id="date_from" name="date_from"
                                           data-fl-label="วันที่ปิดจบงาน ตั้งแต่" data-fl-default="{{ now()->format('Y-m-d') }}"
                                           autocomplete="off" placeholder="วว/ดด/ปปปป" value="{{ $date_from }}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="date_to">ถึง</label>
                                    <input type="text" class="form-control flatpickr-date" id="date_to" name="date_to"
                                           data-fl-label="ถึง" data-fl-default="{{ now()->format('Y-m-d') }}"
                                           autocomplete="off" placeholder="วว/ดด/ปปปป" value="{{ $date_to }}">
                                </div>
                                <div class="col-md-3 text-end">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-search me-1"></i> ค้นหา
                                    </button>
                                </div>
                            </div>
                        </form>
                        </div>
                        {{-- /#plFilterBox --}}
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="ocrTable" class="table table-bordered table-striped align-middle">
                                <thead class="table-light text-center">
                                    <tr>
                                        {{-- เอาคอลัมน์ # ออก (06/12/2569 ตามที่ผู้ใช้สั่ง — หน้านี้ไม่มีคอลัมน์จัดการ) --}}
                                        <th rowspan="2" class="align-middle">รหัสสินค้า</th>
                                        <th rowspan="2" class="align-middle">ตามคำสั่งลูกค้าเพื่อ</th>
                                        <th rowspan="2" class="align-middle">เลขที่ใบทบทวนคำสั่งซื้อ</th>
                                        <th rowspan="2" class="align-middle">กำหนดเสร็จเดิม</th>
                                        <th rowspan="2" class="align-middle">ขอเลื่อนเป็นวันที่</th>
                                        <th colspan="2">เปลี่ยนน้ำหนัก</th>
                                        <th rowspan="2" class="align-middle">สาเหตุ</th>
                                    </tr>
                                    <tr>
                                        <th>จาก</th>
                                        <th>เป็น</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($rows as $i => $row)
                                        <tr>
                                            <td>{{ $row['itemno'] ?: '-' }}</td>
                                            <td>{{ $row['custname'] ?: '-' }}</td>
                                            <td>{{ $row['red_bill_code'] ?: '-' }}</td>
                                            {{-- data-order = ค่า Y-m-d / ตัวเลขดิบ เพื่อให้ DataTables เรียงตามค่าจริง --}}
                                            <td class="text-center" data-order="{{ $sortDate($row['due_original']) }}">{{ $row['due_original'] ? $fmtDate($row['due_original']) : '' }}</td>
                                            <td class="text-center" data-order="{{ $sortDate($row['due_postpone']) }}">{{ $row['due_postpone'] ? $fmtDate($row['due_postpone']) : '' }}</td>
                                            @if (!empty($row['show_weight']))
                                            <td class="text-end" data-order="{{ (float) ($row['weight_from'] ?? 0) }}">{{ $fmtNum($row['weight_from']) }}</td>
                                            <td class="text-end" data-order="{{ (float) ($row['weight_to'] ?? 0) }}">{{ (float) ($row['weight_to'] ?? 0) == 0 ? '' : $fmtNum($row['weight_to']) }}</td>{{-- เป็น = 0 → ช่องว่าง (เดิม "-" 08/11/2569 · เปลี่ยน 16/12/2569) --}}
                                            @else
                                            {{-- เปลี่ยนแค่ senddate (ไม่ได้ปิดจบงานในช่วง) = ช่องน้ำหนักว่าง (16/12/2569) --}}
                                            <td class="text-end" data-order="-1"></td>
                                            <td class="text-end" data-order="-1"></td>
                                            @endif
                                            <td>@if (!empty($row['closed_in_range']))<span class="badge bg-label-danger me-1">ตัดจบ</span>@endif{{ $row['reason'] }}</td>{{-- ป้ายตัดจบ = Order ปิดจบงานในช่วง (16/12/2569) --}}
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                @if($searched)
                                                    ไม่พบข้อมูล Order ที่ปิดจบงาน หรือมีการเปลี่ยน senddate ในช่วงวันที่ที่เลือก
                                                @else
                                                    เลือกช่วงวันที่แล้วกด "ค้นหา" เพื่อแสดงข้อมูล
                                                @endif
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
@endsection

@section('script')
@include('production-planning.partials.filter-toggle-js')
<script>
    // flatpickr: บังคับช่องวันที่แสดง d/m/Y เหมือนกันทุกเครื่อง แต่ค่าจริง (input.value) ยังเป็น Y-m-d
    // → form GET submit และลิงก์ PDF ยังส่ง Y-m-d ให้ server เหมือนเดิม ไม่ต้องแก้ฝั่ง PHP
    $('.flatpickr-date').each(function () {
        if (!this._flatpickr) flatpickr(this, {
            dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true
        });
    });

@if($rows->isNotEmpty())
    // ตารางนี้ render ทุกแถวจากฝั่ง server (ไม่ใช่ serverSide) จึงใช้ DataTables ฝั่ง client เพื่อคลิก sort หัวคอลัมน์
    // - ปิด paging/searching/info เพื่อคงพฤติกรรมเดิม (แสดงทุกแถว + ใช้ช่องค้นหา/ช่วงวันที่ของฟอร์มด้านบน)
    // - order: [] = คงลำดับเริ่มต้นจาก server (end_close_date, id) · คอลัมน์ # + การ renumber เอาออกแล้ว (06/12/2569)
    var ocrTable = $('#ocrTable').DataTable({
        paging: false,
        info: false,
        searching: false,
        lengthChange: false,
        autoWidth: false,
        order: [],
    });
@endif

    // แถบตัวกรองแบบพับได้ — ปุ่ม "ล้างตัวกรอง" = เปิดหน้าใหม่โดยไม่ส่งเงื่อนไข (ช่วงวันที่กลับเป็นวันนี้) (07/11/2569)
    plInitFilterToggle({
        box: '#plFilterBox',
        reset: function () { window.location.href = '{{ route('production.orderchange.index') }}'; }
    });
</script>
@endsection
