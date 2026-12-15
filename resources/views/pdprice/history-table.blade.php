{{-- ประวัติการแก้ไขราคาทุน — คืนจาก PdPriceController::history() 15/12/2569
     โครงเดียวกับ color-rate/history-table · ค่าที่เปลี่ยนแสดงเป็น "เดิม → ใหม่" --}}
@php
    $money = function ($v) {
        if ($v === null || $v === '') {
            return '-';
        }
        return preg_replace('/(\.\d\d)0{1,2}$/', '$1', number_format((float) $v, 4));
    };
    $text = function ($v) {
        return ($v === null || $v === '') ? '-' : (string) $v;
    };
    // เพิ่ม = ค่าใหม่ · ลบ = ค่าเดิม (ขีดฆ่า) · แก้ไข = เดิม → ใหม่ (เฉพาะที่เปลี่ยน)
    $cell = function ($r, $field, $fmt) {
        $old = $fmt($r->{'old_'.$field});
        $new = $fmt($r->{'new_'.$field});
        if ($r->action === 'create') {
            return e($new);
        }
        if ($r->action === 'delete') {
            return '<span class="text-decoration-line-through text-muted">'.e($old).'</span>';
        }
        if ($old === $new) {
            return '<span class="text-muted">'.e($new).'</span>';
        }

        return '<span class="text-muted">'.e($old).'</span> <i class="ti ti-arrow-right ti-xs"></i> <strong class="text-primary">'.e($new).'</strong>';
    };
@endphp

<div class="small text-muted mb-2">
    พบ {{ number_format($total) }} รายการ
    @if ($total > $limit)
        — แสดง {{ number_format($limit) }} รายการล่าสุด
    @endif
</div>

<div class="table-responsive">
    <table class="table table-sm table-hover mb-0 w-100">
        <thead class="table-light">
            <tr>
                <th class="text-nowrap">วันเวลาที่แก้</th>
                <th class="text-center">การกระทำ</th>
                <th>รหัสสินค้า</th>
                <th class="text-end text-nowrap">ราคาทุน</th>
                <th>ผู้แก้ไข</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                @php $a = $actions[$r->action] ?? ['label' => $r->action, 'badge' => 'bg-label-secondary']; @endphp
                <tr>
                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->changed_at)->format('d/m/Y H:i') }}</td>
                    <td class="text-center"><span class="badge {{ $a['badge'] }}">{{ $a['label'] }}</span></td>
                    <td class="text-nowrap">{!! $cell($r, 'PdCode', $text) !!}</td>
                    <td class="text-end text-nowrap">{!! $cell($r, 'Price', $money) !!}</td>
                    <td>{{ $r->changed_by_name ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">ยังไม่มีประวัติการแก้ไข</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
