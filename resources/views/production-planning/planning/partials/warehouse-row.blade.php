{{-- แถวการเข้าคลัง 1 แถว ในฟอร์มแก้ไข Planning Item (18/12/2569 — แยกเป็น partial ตอนเพิ่มช่อง "เกรด")
     $row = PlanningWarehouse (แถวเดิม) หรือ null (แถวใหม่ / <template id="warehouse_row_tpl">)
     $locked = true → จบงานแล้ว: อ่านอย่างเดียว ไม่มี name (ไม่ถูกส่ง) ไม่มีปุ่มลบ
     $received = true → คลังรับเข้าสต๊อกแล้ว: แสดงเป็นข้อความ ไม่ถูกส่ง (server ก็ไม่แตะ — PlanningWarehouse::mergeRows)
     ความกว้างคอลัมน์ 3/3/2/3/1 ต้องตรงกับหัวคอลัมน์ใน planning-item-form --}}
@php
    $locked   = $locked ?? false;
    $received = $received ?? false;
    $grades   = \App\Models\PlanningPacking::grades();
    $curGrade = $row->warehouse_grade ?? '';
    $dtView   = $row && $row->warehouse_datetime ? \Carbon\Carbon::parse($row->warehouse_datetime)->format('d/m/Y H:i') : '';
    $dtValue  = $row && $row->warehouse_datetime ? \Carbon\Carbon::parse($row->warehouse_datetime)->format('Y-m-d H:i') : '';
    $weight   = $row && $row->weight_warehouse !== null ? number_format((float) $row->weight_warehouse, 2) : '';
@endphp
<div class="row g-2 align-items-center mb-2 warehouse-row">
    @if($received)
        <div class="col-md-3">{{ $dtView }}</div>
        <div class="col-md-3 text-end">{{ $weight }}</div>
        <div class="col-md-2">{{ $curGrade ?: '-' }}</div>
        <div class="col-md-4">{{ $row->warehouse_remark }} <span class="badge bg-label-success" title="แก้ไขไม่ได้ ต้องยกเลิกเอกสารรับเข้าในระบบคลังก่อน"><i class="ti ti-lock me-1"></i>คลังรับเข้าแล้ว</span></div>
    @elseif($locked)
        <div class="col-md-3"><input type="text" class="form-control form-control-sm" value="{{ $dtView }}" disabled></div>
        <div class="col-md-3"><input type="text" class="form-control form-control-sm text-end" value="{{ $weight }}" disabled></div>
        <div class="col-md-2"><input type="text" class="form-control form-control-sm" value="{{ $curGrade }}" disabled></div>
        <div class="col-md-3"><input type="text" class="form-control form-control-sm" value="{{ $row->warehouse_remark ?? '' }}" disabled></div>
        <div class="col-md-1"></div>
    @else
        <div class="col-md-3">
            <input type="hidden" name="warehouse_id[]" value="{{ $row->id ?? '' }}">
            <input type="text" name="warehouse_datetime[]" class="form-control form-control-sm flatpickr-datetime" autocomplete="off" placeholder="วว/ดด/ปปปป ชช:นน" value="{{ $dtValue }}">
        </div>
        <div class="col-md-3"><input type="text" name="weight_warehouse[]" inputmode="decimal" class="form-control form-control-sm js-number-format" placeholder="0.00" value="{{ $weight }}"></div>
        <div class="col-md-2">
            <select name="warehouse_grade[]" class="form-select form-select-sm">
                <option value="">-- เกรด --</option>
                @foreach($grades as $g)
                    <option value="{{ $g }}" @selected($curGrade === $g)>{{ $g }}</option>
                @endforeach
                @if($curGrade !== '' && !in_array($curGrade, $grades, true))
                    <option value="{{ $curGrade }}" selected>{{ $curGrade }} (ค่าเดิม)</option>
                @endif
            </select>
        </div>
        <div class="col-md-3"><input type="text" name="warehouse_remark[]" class="form-control form-control-sm" placeholder="หมายเหตุการเข้าคลัง" value="{{ $row->warehouse_remark ?? '' }}"></div>
        <div class="col-md-1"><button type="button" class="btn btn-sm btn-outline-danger btn_remove_warehouse" title="ลบ"><i class="ti ti-trash"></i></button></div>
    @endif
</div>
