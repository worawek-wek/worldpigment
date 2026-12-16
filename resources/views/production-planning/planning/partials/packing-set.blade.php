{{-- ชุดการบรรจุ 1 ชุด ในฟอร์มแก้ไข Planning Item (16/12/2569 ตามที่ผู้ใช้สั่ง)
     $row = PlanningPacking (แถวเดิม) หรือ null (ชุดใหม่ว่าง) · $locked = จบงานแล้ว (อ่านอย่างเดียว ไม่มี name → ไม่ถูกส่ง)
     บรรทัด 1: วันเวลาที่บรรจุเสร็จ · น้ำหนักบรรจุได้ · เกรด
     บรรทัด 2: นน.เข้าคลัง · นน.ต่อหน่วย · หมายเหตุ · ลบ
     class packing-row คงเดิม — JS (เพิ่ม/ลบ/รวมน้ำหนัก/ปุ่ม End Job) อ้างชื่อนี้ --}}
@php
    $locked   = $locked ?? false;
    $grades   = (array) config('planning.packing_grades', []);
    $curGrade = $row->pack_grade ?? '';
    $fmt      = fn ($v, $d = 2) => $v !== null && $v !== '' ? number_format((float) $v, $d) : '';
    $n        = fn ($name) => $locked ? '' : 'name="' . $name . '[]"';
    $dis      = $locked ? 'disabled' : '';
@endphp
<div class="packing-row border rounded p-2 mb-2 bg-white">
    <div class="row g-2">
        <div class="col-md-5">
            <label class="form-label small mb-0">วันเวลาที่บรรจุเสร็จ (Packing Datetime)</label>
            @if($locked)
                <input type="text" class="form-control form-control-sm" disabled
                    value="{{ $row && $row->packing_datetime ? \Carbon\Carbon::parse($row->packing_datetime)->format('d/m/Y H:i') : '' }}">
            @else
                <input type="hidden" name="packing_id[]" value="{{ $row->id ?? '' }}">
                {{-- flatpickr แบบมีเวลา: ช่องที่เห็นแสดง d/m/Y H:i แต่ค่าจริงส่ง Y-m-d H:i --}}
                <input type="text" name="packing_datetime[]" class="form-control form-control-sm flatpickr-datetime" autocomplete="off" placeholder="วว/ดด/ปปปป ชช:นน"
                    value="{{ $row && $row->packing_datetime ? \Carbon\Carbon::parse($row->packing_datetime)->format('Y-m-d H:i') : '' }}">
            @endif
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-0">น้ำหนักบรรจุได้ (Weight Packing)</label>
            <input type="text" {!! $n('weight_packing') !!} inputmode="decimal" class="form-control form-control-sm js-number-format text-end" placeholder="0.00"
                value="{{ $fmt($row->weight_packing ?? null) }}" {{ $dis }}>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-0">เกรด (Pack Grade)</label>
            <select {!! $n('pack_grade') !!} class="form-select form-select-sm" {{ $dis }}>
                <option value="">-- เลือก --</option>
                @foreach($grades as $g)
                    <option value="{{ $g }}" @selected($curGrade === $g)>{{ $g }}</option>
                @endforeach
                @if($curGrade !== '' && !in_array($curGrade, $grades, true))
                    <option value="{{ $curGrade }}" selected>{{ $curGrade }} (ค่าเดิม)</option>
                @endif
            </select>
        </div>
    </div>
    <div class="row g-2 mt-0 align-items-end">
        <div class="col-md-4">
            <label class="form-label small mb-0">นน.เข้าคลัง (Pack Weight Warehouse)</label>
            <input type="text" {!! $n('pack_weight_warehouse') !!} inputmode="decimal" class="form-control form-control-sm js-number-format text-end" placeholder="0.00"
                value="{{ $fmt($row->pack_weight_warehouse ?? null) }}" {{ $dis }}>
        </div>
        <div class="col-md-3">
            <label class="form-label small mb-0">นน.ต่อหน่วย (Pack Weight Unit)</label>
            <input type="text" {!! $n('pack_weight_unit') !!} inputmode="decimal" class="form-control form-control-sm js-number-format text-end" placeholder="0.00"
                value="{{ $fmt($row->pack_weight_unit ?? null) }}" {{ $dis }}>
        </div>
        <div class="col-md-4">
            <label class="form-label small mb-0">หมายเหตุการบรรจุ (Pack Remark)</label>
            <input type="text" {!! $n('pack_remark') !!} class="form-control form-control-sm" placeholder="หมายเหตุการบรรจุ"
                value="{{ $row->pack_remark ?? '' }}" {{ $dis }}>
        </div>
        <div class="col-md-1 text-end">
            @unless($locked)
                <button type="button" class="btn btn-sm btn-outline-danger btn_remove_packing" title="ลบชุดนี้"><i class="ti ti-trash"></i></button>
            @endunless
        </div>
    </div>
</div>
