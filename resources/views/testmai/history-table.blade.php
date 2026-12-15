{{-- ประวัติการแก้ไขใบเทส — คืนจาก TestMaiController::history() 15/12/2569
     โครงเดียวกับ pdprice/history-table · ช่องที่เปลี่ยนแสดงเป็น "คอลัมน์: เดิม → ใหม่" --}}
@php
    $fmt = function ($v) {
        if ($v === null || $v === '') {
            return '-';
        }
        if (is_float($v) || is_int($v)) {
            return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
        }
        // วันที่ 00:00:00 = แสดงแค่วัน
        if (preg_match('/^(\d{4})-(\d\d)-(\d\d) 00:00:00$/', $v, $m)) {
            return $m[3].'/'.$m[2].'/'.$m[1];
        }
        return \Illuminate\Support\Str::limit((string) $v, 60);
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
                <th class="text-nowrap">Test No.</th>
                <th>รายละเอียด</th>
                <th>ผู้แก้ไข</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                @php
                    $a = $actions[$r->action] ?? ['label' => $r->action, 'badge' => 'bg-label-secondary'];
                    $changes = is_array($r->changes) ? $r->changes : [];
                @endphp
                <tr>
                    <td class="text-nowrap">{{ \Carbon\Carbon::parse($r->changed_at)->format('d/m/Y H:i') }}</td>
                    <td class="text-center"><span class="badge {{ $a['badge'] }}">{{ $a['label'] }}</span></td>
                    <td class="text-nowrap">
                        @if ($r->action === 'update' && $r->old_TestNo !== $r->new_TestNo)
                            <span class="text-muted">{{ $r->old_TestNo }}</span> <i class="ti ti-arrow-right ti-xs"></i>
                            <strong class="text-primary">{{ $r->new_TestNo }}</strong>
                        @elseif ($r->action === 'delete')
                            <span class="text-decoration-line-through text-muted">{{ $r->old_TestNo }}</span>
                        @else
                            {{ $r->new_TestNo ?? $r->old_TestNo }}
                        @endif
                    </td>
                    <td class="small">
                        @foreach ($changes as $col => $c)
                            @continue($col === 'TestNo')
                            <div>
                                <strong>{{ $col }}</strong>:
                                @if ($r->action === 'create')
                                    {{ $fmt($c[1] ?? null) }}
                                @elseif ($r->action === 'delete')
                                    <span class="text-decoration-line-through text-muted">{{ $fmt($c[0] ?? null) }}</span>
                                @else
                                    <span class="text-muted">{{ $fmt($c[0] ?? null) }}</span>
                                    <i class="ti ti-arrow-right ti-xs"></i>
                                    <strong class="text-primary">{{ $fmt($c[1] ?? null) }}</strong>
                                @endif
                            </div>
                        @endforeach
                    </td>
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
