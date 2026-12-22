{{-- ตาราง Stock Card (โหลดผ่าน AJAX) — 22/12/2569 · 1 แถว = 1 ชั้นต้นทุนที่เคลื่อนไหว --}}
@php($n = fn ($v) => \App\Services\WhStock::num($v))
<div class="mb-2">
    <strong>{{ $item->code }}</strong> {{ $item->name !== $item->code ? $item->name : '' }} ·
    รับ <strong>{{ $n($in) }}</strong> · จ่าย <strong>{{ $n($out) }}</strong> · คงเหลือ <strong>{{ $n($qty) }}</strong> {{ $item->unit?->name }} · มูลค่า <strong>{{ number_format($amount, 2) }}</strong> บาท
</div>
<div class="table-responsive">
    <table class="table table-sm table-striped table-hover text-nowrap">
        <thead class="table-light"><tr>
            <th>วันที่</th><th>เลขที่เอกสาร</th><th>รายการ</th><th>อ้างอิง</th><th>Lot</th><th>เกรด</th><th>คลัง</th><th>จุดเก็บ</th>
            <th class="text-end">รับ</th><th class="text-end">จ่าย</th><th class="text-end">คงเหลือ</th><th class="text-end">ต้นทุน/หน่วย</th><th class="text-end">มูลค่าคงเหลือ</th><th>ผู้ทำรายการ</th>
        </tr></thead>
        <tbody>
            <tr class="fw-semibold"><td colspan="10">ยอดยกมา ก่อน {{ \Carbon\Carbon::parse($from)->format('d/m/Y') }}</td><td class="text-end">{{ $n($open->qty) }}</td><td></td><td class="text-end">{{ number_format((float) $open->amount, 2) }}</td><td></td></tr>
            @forelse ($rows as $m)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($m->move_date)->format('d/m/Y') }}</td><td>{{ $m->doc_no }}</td>
                    <td class="{{ $m->is_void === 'Y' ? 'text-danger' : '' }}">{{ $m->label }}</td><td>{{ $m->ref_no ?? '-' }}</td><td>{{ $m->lot_no ?? '-' }}</td><td>{{ $m->grade ?? '-' }}</td><td>{{ $m->wh_code }}</td><td>{{ $m->loc_code ?? '-' }}</td>
                    <td class="text-end text-success">{{ $m->qty > 0 ? $n($m->qty) : '' }}</td><td class="text-end text-danger">{{ $m->qty < 0 ? $n(-$m->qty) : '' }}</td>
                    <td class="text-end fw-semibold">{{ $n($m->balance) }}</td><td class="text-end">{{ number_format((float) $m->unit_cost, 2) }}</td><td class="text-end">{{ number_format($m->balance_amount, 2) }}</td><td>{{ $m->by ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="14" class="text-center text-muted">ไม่มีรายการในช่วงวันที่นี้</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
