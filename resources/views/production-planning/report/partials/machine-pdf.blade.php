<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: 'sarabun', sans-serif; }
        body { font-size: 9px; color: #000; }
        .title { text-align: center; font-size: 14px; font-weight: bold; margin-bottom: 2px; }
        .summary { text-align: center; font-size: 9px; margin-bottom: 6px; color: #333; }
        /* table-layout: fixed → คุมความกว้างคอลัมน์ตามที่กำหนดจริง + ข้อความยาวตัดบรรทัดแทนดันคอลัมน์กว้าง (2026-09-12) */
        table.data { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.data th, table.data td { border: 1px solid #000; padding: 1px 2px; font-size: 8px; }
        table.data th { background-color: #e9ecef; text-align: center; }
        /* คอลัมน์ วันที่ลงแผน (inplan) พื้นน้ำเงิน — ให้เหมือนฝั่งเว็บ */
        table.data th.col-inplan, table.data td.col-inplan { background-color: #cfe2ff; color: #084298; }
        /* หัวเครื่องจักร ตัวใหญ่ขึ้น (14/12/2569 ตามที่ผู้ใช้สั่ง) */
        .group-row td { background-color: #f1f3f5; font-weight: bold; font-size: 11px; padding: 3px 4px; }
        .step-row td { background-color: #f8f9fa; font-style: italic; }
        /* เส้นแนวนอนภายในงานเดียวกัน (ระหว่างขั้นตอน และระหว่างขั้นตอนกับแถว planning) ให้บาง+จาง
           เพื่อให้อ่านว่าเป็นกลุ่มเดียวกัน — เส้นขอบนอก/แนวตั้งยังเป็น 1px ดำเหมือนเดิม */
        .step-row td { border-top: 0.4px solid #c7ccd1; border-bottom: 0.4px solid #c7ccd1; }
        .prod-row.grouped td { border-top: 0.4px solid #c7ccd1; }
        .sum-row td { font-weight: bold; }
        /* แถวเตือน Complaint ใต้แถวงาน (01/12/2569) — ⚠ ต้องบังคับฟอนต์ dejavu ที่ตัว span เพราะ Garuda ไม่มี glyph นี้ */
        .warn-row td { background-color: #fff1f2; color: #dc2626; border-top: 0.4px solid #c7ccd1; }
        .warn-row .warn-note { color: #555; font-weight: normal; }
        .warn-icon { font-family: dejavusanscondensed; }
        /* บล็อกเครื่องจักร: ไม่ตัดกลางบล็อก + เว้นระยะระหว่างบล็อก (14/12/2569) */
        table.block { page-break-inside: avoid; margin-bottom: 14px; } /* gap ระหว่างเครื่องจักร (เพิ่ม 3 → 14px 14/12/2569) */
        .text-center { text-align: center; }
        .text-end { text-align: right; }
    </style>
</head>
<body>
@foreach($sections as $sec)
    {{-- คอลัมน์ข้อมูลสินค้า (Resin/Temp/CODE/Packaging/Batch/สุ่มตัวอย่าง) แสดงเฉพาะแผนก CP — แผนกอื่นซ่อน (2026-09-12) --}}
    @php $showProd = ($sec['dept'] === 'CP'); @endphp
    {{-- ขึ้นหน้าใหม่ต่อ section พร้อมสลับแนวกระดาษ: CP=แนวนอน(L), แผนกอื่น=แนวตั้ง(P) (2026-09-12)
         หน้าแรกไม่ต้องมี <pagebreak> (constructor ตั้งแนวให้แล้วจากแผนก section แรก) --}}
    @if(!$loop->first)
        <pagebreak orientation="{{ $showProd ? 'L' : 'P' }}" />
    @endif
    <div class="dept-section">
    <div class="title">รายงานผลิตตามเครื่องจักร</div>
    <div class="summary">{{ $sec['summary'] }}</div>

    {{-- ตารางเต็มความกว้างกระดาษทั้ง CP (แนวนอน) และแผนกอื่น (แนวตั้ง) — คอลัมน์กำหนดความกว้างตายตัว
         ส่วน Remark เป็นคอลัมน์ยืดหยุ่นรับพื้นที่ที่เหลือ จึงเต็มหน้าพอดีเสมอ (2026-09-12) --}}
    {{-- 1 เครื่องจักร = 1 ตาราง + page-break-inside: avoid (14/12/2569 ตามที่ผู้ใช้สั่ง)
         บล็อกที่ไม่พอพื้นที่ที่เหลือของหน้า → ขึ้นหน้าใหม่ทั้งบล็อก (ไม่ตัดกลางเครื่อง)
         บล็อกที่ยาวเกิน 1 หน้าเต็ม → ตัดข้ามหน้าตามปกติ (tableMinSizePriority + shrink_tables_to_fit=1 ใน machinePdf())
         หัวคอลัมน์พิมพ์ซ้ำทุกบล็อก เพราะบล็อกไหนก็อาจขึ้นต้นหน้าใหม่ --}}
    @php $rownum = 0; @endphp
    @forelse($sec['blocks'] as $group)
    <table class="data block">
        @include('production-planning.report.partials.machine-pdf-head')
        <tbody>
                @php $machineLabel = $group['machine'] !== '' ? $group['machine'] : 'ไม่ระบุเครื่องจักร'; $groupSum = 0; @endphp
                <tr class="group-row">
                    <td colspan="{{ $showProd ? 17 : 11 }}">เครื่องจักร: {{ $machineLabel }}@if(!empty($group['speed_rpm'])) (Speed RPM: {{ $group['speed_rpm'] }})@endif</td>
                </tr>
                @foreach($group['items'] as $it)
                    @php $groupSum += (float) ($it->quantity ?? 0); $hasSteps = count($it->steps) > 0; @endphp
                    {{-- แถวขั้นตอน "สถานะวิธีการผลิต / การล้าง" (แสดงก่อนแถวผลิต) --}}
                    @foreach($it->steps as $s)
                        <tr class="step-row">
                            <td class="text-center">↳</td>
                            <td class="text-center">{{ $s->work_date ? \Carbon\Carbon::parse($s->work_date)->format('d/m/Y') : '-' }}</td>
                            <td colspan="{{ $showProd ? 15 : 9 }}">
                                ขั้นตอน: {{ $s->method_name ?: '-' }}
                                ({{ $s->start_time ? substr($s->start_time, 0, 5) : '--' }}–{{ $s->end_time ? substr($s->end_time, 0, 5) : '--' }})
                            </td>
                        </tr>
                    @endforeach
                    {{-- แถวผลิตสินค้า --}}
                    <tr class="prod-row {{ $hasSteps ? 'grouped' : '' }}">
                        <td class="text-center">{{ ++$rownum }}</td>
                        <td class="text-center col-inplan">{{ $it->inplan ? \Carbon\Carbon::parse($it->inplan)->format('d/m/Y') : '-' }}</td>
                        <td class="text-center">{{ $it->senddate ? \Carbon\Carbon::parse($it->senddate)->format('d/m/Y') : '' }}</td> {{-- Revise = senddate (กำหนดส่งทบทวน) --}}
                        <td>{{ $it->cust_name ?: '-' }}</td>
                        <td class="text-center">{{ $it->red_bill_code ?: '-' }}</td>
                        <td>{{ $it->itemno ?: '-' }}</td>
                        <td class="text-center">{{ $it->lot ?: '-' }}</td>
                        <td class="text-end">{{ $it->quantity !== null ? number_format($it->quantity, 2) : '-' }}</td>
                        <td class="text-end">{{ $it->weight !== null ? number_format($it->weight, 2) : '' }}</td> {{-- TP = น้ำหนัก TP (Weight) --}}
                        @if($showProd)
                        <td>{{ $it->product_resin ?: '' }}</td> {{-- Resin (tb_products.resin) --}}
                        <td class="text-center">{{ $it->product_temp ?: '' }}</td> {{-- Temp (temp.Temp1 via tb_products.temp_id) --}}
                        <td>{{ $it->product_code_val ?: '' }}</td> {{-- CODE (tb_products.code) --}}
                        <td class="text-center">{{ $it->product_pack ?: '' }}</td> {{-- Packaging (tb_products.pack) --}}
                        <td class="text-center">{{ $it->product_batch ?: '' }}</td> {{-- Batch (tb_products.batch) --}}
                        <td>{{ $it->product_sampling ?: '' }}</td> {{-- สุ่มตัวอย่าง (tb_products.sampling) --}}
                        @endif
                        <td class="text-center">{{ $it->cycles ?: '-' }}</td> {{-- รอบการผลิต (tb_planning.cycles) — ย้ายมาก่อน Remark (2026-09-14) --}}
                        <td>{{ $it->planning_remark ?: '' }}</td> {{-- Remark = หมายเหตุวางแผน (tb_planning.planning_remark) --}}
                    </tr>
                    {{-- Item No ตรงกับรหัสสินค้าในระบบ Complaint & NCR (nc.ProdNo) → เตือนใต้แถวงาน (01/12/2569 ตามที่ผู้ใช้สั่ง) --}}
                    @if(!empty($it->complaint_count))
                        <tr class="warn-row">
                            <td></td>
                            <td colspan="{{ $showProd ? 16 : 10 }}">
                                <span class="warn-icon">⚠</span> <b>อ่านข้อควรระวัง ในใบแดง</b>
                                <span class="warn-note">(Item No นี้มีประวัติ Complaint {{ number_format($it->complaint_count) }} เรื่อง)</span>
                            </td>
                        </tr>
                    @endif
                @endforeach
                {{-- แถวรวม — เลื่อน colspan เพราะรอบการผลิตย้ายออกจากคอลัมน์ที่ 6 (2026-09-14):
                     "N รายการ" อยู่ใต้ PRODUCT NO (คอลัมน์ 6) · ผลรวมน้ำหนักอยู่ใต้ น้ำหนักออเดอร์ (คอลัมน์ 8) --}}
                <tr class="sum-row">
                    <td colspan="5" class="text-end">รวม {{ $machineLabel }}</td>
                    <td class="text-center">{{ number_format($group['items']->count()) }} รายการ</td>
                    <td></td>
                    <td class="text-end">{{ number_format($groupSum, 2) }}</td>
                    <td colspan="{{ $showProd ? 9 : 3 }}"></td>
                </tr>
        </tbody>
    </table>
    @empty
    <table class="data">
        @include('production-planning.report.partials.machine-pdf-head')
        <tbody>
                <tr>
                    <td colspan="{{ $showProd ? 17 : 11 }}" class="text-center" style="padding: 14px;">ไม่พบข้อมูลตามเงื่อนไขที่เลือก</td>
                </tr>
        </tbody>
    </table>
    @endforelse
    </div>
@endforeach
</body>
</html>
