{{-- ชุดการบรรจุ 1 ชุด ใน modal อัพเดทสถานะ (Worker) — $row = PlanningPacking (แถวเดิม) หรือ null (ชุดใหม่)
     แถวเดิม: อ่านอย่างเดียว (readonly, ไม่มีปุ่มลบ, ไม่ถูกส่งไป server) · แถวใหม่: กรอกได้ ลบได้ก่อนบันทึก (22/10/2569)
     16/12/2569: เป็นกรอบเดียว 2 บรรทัด มี label ในตัว (เลิกใช้หัวคอลัมน์แยกที่ status-form)
       บรรทัด 1: วันเวลาที่บรรจุเสร็จ · น้ำหนักบรรจุได้ · เกรด
       บรรทัด 2: นน.เข้าคลัง · นน.ต่อหน่วย · หมายเหตุ · ลบ/กุญแจ --}}
@php
    $grades = (array) config('planning.packing_grades', []);
    $fmt    = fn ($v) => $v !== null && $v !== '' ? number_format((float) $v, 2) : '';
@endphp
@if($row)
<div class="border rounded p-2 mb-2 bg-light worker-packing-row wpk-saved">
    <div class="row gx-2 gy-1">
        <div class="col-12 col-md-5">
            <label class="form-label small mb-0">วันเวลาที่บรรจุเสร็จ</label>
            <input type="text" class="form-control form-control-sm bg-light" readonly tabindex="-1"
                   value="{{ $row->packing_datetime ? \Carbon\Carbon::parse($row->packing_datetime)->format('d/m/Y H:i') : '' }}">
        </div>
        <div class="col-6 col-md-4">
            <label class="form-label small mb-0">น้ำหนักบรรจุได้</label>
            <input type="text" class="form-control form-control-sm bg-light text-end" readonly tabindex="-1" value="{{ $fmt($row->weight_packing) }}">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small mb-0">เกรด</label>
            <input type="text" class="form-control form-control-sm bg-light" readonly tabindex="-1" value="{{ $row->pack_grade ?? '' }}">
        </div>
    </div>
    <div class="row gx-2 gy-1 mt-0 align-items-end">
        <div class="col-6 col-md-4">
            <label class="form-label small mb-0">นน.เข้าคลัง</label>
            <input type="text" class="form-control form-control-sm bg-light text-end" readonly tabindex="-1" value="{{ $fmt($row->pack_weight_warehouse) }}">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small mb-0">นน.ต่อหน่วย</label>
            <input type="text" class="form-control form-control-sm bg-light text-end" readonly tabindex="-1" value="{{ $fmt($row->pack_weight_unit) }}">
        </div>
        <div class="col-10 col-md-4">
            <label class="form-label small mb-0">หมายเหตุ</label>
            <input type="text" class="form-control form-control-sm bg-light" readonly tabindex="-1" value="{{ $row->pack_remark ?? '' }}">
        </div>
        <div class="col-2 col-md-1 text-center pb-1">
            <i class="ti ti-lock text-success fs-5" title="ข้อมูลที่บันทึกแล้ว แก้ไข/ลบไม่ได้"></i>
        </div>
    </div>
</div>
@else
<div class="border rounded p-2 mb-2 bg-white worker-packing-row wpk-new">
    <div class="row gx-2 gy-1">
        <div class="col-12 col-md-5">
            <label class="form-label small mb-0">วันเวลาที่บรรจุเสร็จ</label>
            <input type="text" class="form-control form-control-sm wpk-datetime" autocomplete="off">
        </div>
        <div class="col-6 col-md-4">
            <label class="form-label small mb-0">น้ำหนักบรรจุได้</label>
            <input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma wpk-weight">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small mb-0">เกรด</label>
            <select class="form-select form-select-sm wpk-grade">
                <option value="">-- เลือก --</option>
                @foreach($grades as $g)
                    <option value="{{ $g }}">{{ $g }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="row gx-2 gy-1 mt-0 align-items-end">
        <div class="col-6 col-md-4">
            <label class="form-label small mb-0">นน.เข้าคลัง</label>
            <input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma wpk-weight-wh">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small mb-0">นน.ต่อหน่วย</label>
            <input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma wpk-weight-unit">
        </div>
        <div class="col-10 col-md-4">
            <label class="form-label small mb-0">หมายเหตุ</label>
            <input type="text" class="form-control form-control-sm wpk-remark" maxlength="1000">
        </div>
        <div class="col-2 col-md-1 text-center">
            <button type="button" class="btn btn-sm btn-outline-danger btn_worker_remove_packing" title="ลบชุดใหม่"><i class="ti ti-trash"></i></button>
        </div>
    </div>
</div>
@endif
