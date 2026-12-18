<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: 'sarabun', sans-serif; }
        body { font-size: 9px; color: #000; }
        .title { text-align: center; font-size: 14px; font-weight: bold; margin-bottom: 6px; }
        .subtitle { text-align: center; font-size: 9px; color: #444; margin: -3px 0 6px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #000; padding: 2px 3px; font-size: 8px; }
        table.data th { background-color: #e9ecef; text-align: center; }
        /* Inplan พื้นน้ำเงิน, Custwant พื้นแดง — ให้เหมือนฝั่งเว็บ */
        table.data th.col-inplan, table.data td.col-inplan { background-color: #cfe2ff; color: #084298; }
        table.data th.col-custwant, table.data td.col-custwant { background-color: #f8d7da; color: #842029; }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
    </style>
</head>
<body>
    {{-- 16/12/2569: หัวรายงานส่งมาจาก controller (หน้าแผนการผลิต Order ใช้ผังเดียวกัน) --}}
    <div class="title">{{ $title ?? 'รายงานวางแผนการผลิต' }}</div>
    {{-- 18/12/2569: เงื่อนไขการค้นหาที่เลือก (ส่งมาจาก Order Plan) — ตัวเล็กใต้หัวรายงาน --}}
    @if (!empty($subtitle))
        <div class="subtitle">เงื่อนไข: {{ $subtitle }}</div>
    @endif

    <table class="data">
        <thead>
            <tr>
                {{-- 16/12/2569: เพิ่ม Lot + น้ำหนักบรรจุ — คอลัมน์อื่นแคบลง 1% (11 คอลัมน์) ให้รวมยัง 100% --}}
                <th style="width: 2%;">#</th>
                <th style="width: 5%;">Orderno</th>
                <th style="width: 6%;">เลขที่ใบเบิก</th>
                <th style="width: 4%;">Company</th>
                <th class="col-inplan" style="width: 6%;">Inplan</th>
                {{-- 12/11/2569: วันที่กำหนดทบทวนล่าสุด (tb_planning.senddate) — ความกว้างทุกคอลัมน์รวม 100% --}}
                <th style="width: 6%;">SendDate</th>
                <th class="col-custwant" style="width: 6%;">Custwant</th>
                {{-- 14/11/2569: วันเวลาบรรจุเสร็จ กว้างขึ้น + ไม่ตัดบรรทัด · Company / Itemno / น้ำหนัก TP แคบลง (รวมยัง 100%) --}}
                {{-- 18/12/2569: แคบลง 13 → 11% ให้คอลัมน์เกรดเข้าคลัง (สถานะ / ส่งคืนเม็ด Resin แคบลงอีกคอลัมน์ละ 1%) --}}
                <th style="width: 11%;">วันเวลาบรรจุเสร็จ</th>
                {{-- 16/12/2569: ผลรวม tb_planning_packing.weight_packing ทุกแถวของ item (pk_weight) --}}
                <th style="width: 6%;">น้ำหนักบรรจุ</th>
                {{-- 18/12/2569: tb_planning_warehouse.warehouse_grade (หลายแถว = คั่นด้วย ", ") --}}
                <th style="width: 4%;">เกรดเข้าคลัง</th>
                <th style="width: 7%;">Itemno</th>
                {{-- 16/12/2569: tb_planning.lot --}}
                <th style="width: 5%;">Lot</th>
                {{-- เดิม Quantity (tb_planning.quantity) → น้ำหนัก TP (tb_planning.weight) 09/11/2569 --}}
                <th style="width: 5%;">น้ำหนัก TP</th>
                <th style="width: 5%;">MachineNo</th>
                {{-- 15/12/2569: นน.ผลิตได้รวม (tb_planning.weight_produced) ก่อนสถานะ ให้ตรงกับตารางเว็บ — คอลัมน์อื่นแคบลงให้รวมยัง 100% --}}
                <th style="width: 6%;">นน.ผลิตได้รวม</th>
                <th style="width: 6%;">สถานะภายใน</th>
                {{-- 24/11/2569: ส่งคืนเม็ด Resin / เลขที่ใบส่ง — คอลัมน์อื่นแคบลงให้รวมยัง 100% --}}
                <th style="width: 5%;">ส่งคืนเม็ด Resin</th>
                <th style="width: 5%;">เลขที่ใบส่ง</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-center">{{ $row->orderno ?: '-' }}</td>
                    <td class="text-center">{{ $row->red_bill_code ?: '-' }}</td>
                    <td class="text-center">{{ $row->company_display ?: '-' }}</td>
                    <td class="col-inplan text-center">
                        {{ $row->inplan ? \Carbon\Carbon::parse($row->inplan)->format('d/m/Y') : '-' }}
                        @if(!empty($row->work_shift)) ({{ $row->work_shift }})@endif
                    </td>
                    <td class="text-center">
                        {{ $row->senddate ? \Carbon\Carbon::parse($row->senddate)->format('d/m/Y') : '-' }}
                    </td>
                    <td class="col-custwant text-center">
                        {{ $row->custwant ? \Carbon\Carbon::parse($row->custwant)->format('d/m/Y') : '-' }}
                    </td>
                    <td class="text-center" style="white-space: nowrap;">
                        {{ $row->pk_last ? \Carbon\Carbon::parse($row->pk_last)->format('d/m/Y H:i') : '-' }}@if($row->pk_last && ($row->pk_count ?? 0) > 1) ({{ (int) $row->pk_count }} รายการ)@endif
                    </td>
                    <td class="text-end">{{ $row->pk_weight !== null ? number_format((float) $row->pk_weight, 2) : '-' }}</td>
                    <td class="text-center">{{ ($row->wh_grade_text ?? '') !== '' ? $row->wh_grade_text : '-' }}</td>
                    <td>{{ $row->itemno ?: '-' }}</td>
                    <td class="text-center">{{ ($row->lot ?? '') !== '' ? $row->lot : '-' }}</td>
                    <td class="text-end">{{ $row->weight !== null ? number_format($row->weight, 2) : '-' }}</td>
                    <td class="text-center">{{ $row->machine_no ?: '-' }}</td>
                    <td class="text-end">{{ $row->weight_produced !== null && $row->weight_produced !== '' ? number_format((float) $row->weight_produced, 2) : '-' }}</td>
                    <td>{{ $row->inner_status_text }} ({{ $row->end_job_label }})</td>
                    <td>{{ ($row->resin_return ?? '') !== '' ? $row->resin_return : '-' }}</td>
                    <td class="text-center">{{ ($row->delivery_no ?? '') !== '' ? $row->delivery_no : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="18" class="text-center">ไม่พบข้อมูลตามเงื่อนไขที่เลือก</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
