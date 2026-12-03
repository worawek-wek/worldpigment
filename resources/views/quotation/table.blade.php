<div class="table-responsive">
    <table class="table table-striped table-hover align-middle">

        @php
            // สถานะการเรียงปัจจุบัน (ส่งมาจาก controller) — เลือกไอคอนหัวตาราง
            $sortCol = $sort_col ?? 'id';
            $sortDir = $sort_dir ?? 'desc';
            // คอลัมน์ที่กำลังเรียง = ลูกศรขึ้น/ลง (เด่น), ที่เหลือ = ลูกศรจาง
            $sortIcon = function ($col) use ($sortCol, $sortDir) {
                if ($sortCol === $col) {
                    $dir = $sortDir === 'asc' ? 'ti-arrow-up' : 'ti-arrow-down';
                    return '<i class="ti ' . $dir . ' th-sort-icon active"></i>';
                }
                return '<i class="ti ti-arrows-sort th-sort-icon"></i>';
            };
            // class เน้นคอลัมน์ที่กำลังเรียง (ใช้ทั้งหัวตาราง th และ cell td)
            $sortActive = fn ($col) => $sortCol === $col ? ' col-sorted' : '';
        @endphp

        <thead class="table-light">
            <tr class="align-middle">
                {{-- จัดการอยู่ซ้ายสุด + เอาคอลัมน์ลำดับออก (03/12/2569 ตามที่ผู้ใช้สั่ง) --}}
                <th class="align-middle text-center" width="160">จัดการ</th>
                <th class="align-middle th-sort{{ $sortActive('Qdate') }}" data-sort="Qdate">
                    เลขที่ใบเสนอราคา {!! $sortIcon('Qdate') !!}
                    <br>
                    <small class="text-body-secondary fw-normal">วันที่เสนอราคา</small>
                </th>
                <th class="align-middle th-sort{{ $sortActive('Custid') }}" data-sort="Custid">ลูกค้า {!! $sortIcon('Custid') !!}</th>
                {{-- ชนิดสินค้า — ซ่อนไว้ 19/11/2569 ตามที่ผู้ใช้สั่ง (เปิดคืน: @if(true) ทั้งหัวและแถว + colspan แถวว่าง 6 → 7) --}}
                @if(false)
                <th class="align-middle text-center th-sort{{ $sortActive('PDtype') }}" data-sort="PDtype">ชนิดสินค้า {!! $sortIcon('PDtype') !!}</th>
                @endif
                <th class="align-middle text-end th-sort{{ $sortActive('item_count') }}" data-sort="item_count">จำนวนรายการ {!! $sortIcon('item_count') !!}</th>
                <th class="align-middle text-end th-sort{{ $sortActive('total_net') }}" data-sort="total_net">มูลค่ารวม {!! $sortIcon('total_net') !!}</th>
                <th class="align-middle">หมายเหตุ</th>
            </tr>
        </thead>

        <tbody>
            @forelse ($list_data as $key => $row)
                <tr>
                    {{-- จัดการอยู่ซ้ายสุด + เอาคอลัมน์ลำดับออก (03/12/2569 ตามที่ผู้ใช้สั่ง) --}}
                    <td class="text-center">
                        <div class="d-inline-flex gap-1">
                            {{-- @if ($row->Custid)
                                <button class="btn btn-sm btn-icon btn-label-success" title="ประวัติใบเสนอราคาของลูกค้ารายนี้"
                                    onclick="quotationHistory('{{ $row->Custid }}')">
                                    <i class="ti ti-history"></i>
                                </button>
                            @endif --}}
                            <button class="btn btn-sm btn-icon btn-label-secondary" title="ดูรายละเอียด"
                                onclick="quotationView('{{ $row->Qno }}')">
                                <i class="ti ti-eye"></i>
                            </button>
                            <button class="btn btn-sm btn-icon btn-label-primary" title="แก้ไข"
                                onclick="quotationEdit('{{ $row->Qno }}')">
                                <i class="ti ti-edit"></i>
                            </button>
                            {{-- คัดลอกเป็นใบใหม่ (16/10/2569) --}}
                            <button class="btn btn-sm btn-icon btn-label-warning" title="คัดลอกเป็นใบใหม่"
                                onclick="quotationCopy('{{ $row->Qno }}')">
                                <i class="ti ti-copy"></i>
                            </button>
                            <button class="btn btn-sm btn-icon btn-label-info" title="พิมพ์"
                                onclick="quotationPrint('{{ $row->Qno }}')">
                                <i class="ti ti-printer"></i>
                            </button>
                            {{-- ลบ (26/10/2569) — ใบที่มีผู้สร้างต้องป้อนรหัสผ่านของผู้สร้าง (ดู quotationDelete)
                                 ปิดไว้ 29/10/2569 ตามที่ผู้ใช้สั่ง "เอาปุ่มลบออกให้หมด" (เปิดคืน: @if(true)) --}}
                            @if(false)
                            <button class="btn btn-sm btn-icon btn-label-danger" title="ลบ"
                                onclick="quotationDelete('{{ trim($row->Qno) }}')">
                                <i class="ti ti-trash"></i>
                            </button>
                            @endif
                        </div>
                    </td>

                    <td class="{{ $sortActive('Qdate') }}">
                        <span class="badge bg-label-primary mb-1">
                            <i class="ti ti-file-invoice me-1"></i>ใบเสนอราคา
                        </span>
                        <br>
                        <strong class="text-primary">{{ $row->Qno }}</strong>
                        <br>
                        <small class="text-muted">
                            {{ $row->Qdate ? \Carbon\Carbon::parse($row->Qdate)->format('d/m/Y') : '-' }}
                        </small>
                    </td>

                    <td class="{{ $sortActive('Custid') }}">
                        <span class="badge bg-label-secondary mb-1">{{ $row->Custid ?: '-' }}</span>
                        <br>
                        <small>{{ $row->cust_name ?: '—' }}</small>
                    </td>

                    @if(false)
                    <td class="text-center{{ $sortActive('PDtype') }}">
                        @if ($row->PDtype)
                            <span class="badge bg-label-info">{{ $row->PDtype }}</span>
                        @else
                            <span class="text-muted">-</span>
                        @endif
                    </td>
                    @endif

                    <td class="text-end{{ $sortActive('item_count') }}">{{ number_format($row->item_count) }}</td>

                    <td class="text-end{{ $sortActive('total_net') }}">{{ number_format($row->total_net, 2) }}</td>

                    <td>
                        @if ($row->exam == 1)
                            <span class="badge bg-label-warning"><i class="ti ti-flask me-1"></i>พร้อมตัวอย่าง</span>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center py-5 text-muted">
                        <i class="ti ti-database-off fs-2 d-block mb-2 opacity-50"></i>
                        ไม่พบข้อมูลที่ตรงกับเงื่อนไข
                    </td>
                </tr>
            @endforelse
        </tbody>

    </table>
</div>

<div class="cm-pagination-wrap mt-4 mb-3 px-3">
    @include('layout/pagination')
</div>

<style>
    .cm-pagination-wrap .pagination { justify-content: flex-end; margin-bottom: 0; }
</style>
