@extends('./layout/main')

{{-- รับเข้าคลัง → รับเข้าอื่น ๆ (22/12/2569) — WhReceiveOtherController --}}
@section('content')
<div class="container-xxl flex-grow-1 container-p-y">
    @include('warehouse._page-head')

    @include('warehouse._doc-list', ['docButton' => '<button type="button" class="btn btn-primary" id="btn_add"><i class="ti ti-plus me-1"></i>รับเข้า</button>'])
</div>

{{-- ฟอร์มรับเข้า --}}
<div class="modal fade modalHeadDecor" id="recvModal" data-bs-backdrop="static" data-bs-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width: 96vw;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti {{ $page['icon'] }} me-1"></i>{{ $page['title'] }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @if ($warehouses->isEmpty())
                    <div class="alert alert-warning">ยังไม่มีคลังที่เปิดใช้งาน — เพิ่มที่เมนู "ตั้งค่าคลังสินค้า → คลังสินค้า" ก่อน</div>
                @endif
                <div class="row gx-3 gy-2 mb-3">
                    <div class="col-md-3">
                        <label class="form-label" for="r_type">ประเภท <span class="text-danger">*</span></label>
                        <select id="r_type" class="form-select">
                            <option value="">- เลือกประเภท -</option>
                            @foreach ($types as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="r_date">วันที่รับเข้า <span class="text-danger">*</span></label>
                        <input type="text" id="r_date" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="r_ref">เลขที่อ้างอิง</label>
                        <input type="text" id="r_ref" class="form-control" maxlength="50">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="r_remark">หมายเหตุ</label>
                        <input type="text" id="r_remark" class="form-control" maxlength="255">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle recv-lines">
                        <thead class="table-light"><tr>
                            <th></th><th style="min-width:260px">สินค้า *</th><th style="min-width:130px">Lot</th>
                            <th style="min-width:150px">คลัง *</th><th style="min-width:140px">จุดเก็บ</th>
                            <th style="min-width:85px">ถุง</th><th style="min-width:90px">กก./ถุง</th><th style="min-width:90px">เศษ</th>
                            <th style="min-width:120px">จำนวนรวม *</th><th style="min-width:130px">ต้นทุน/หน่วย *</th><th class="text-end" style="min-width:110px">มูลค่า</th>
                        </tr></thead>
                        <tbody id="recvLines"></tbody>
                        <tfoot><tr>
                            <td colspan="8"><button type="button" class="btn btn-sm btn-label-primary" id="btn_line"><i class="ti ti-plus me-1"></i>เพิ่มรายการ</button></td>
                            <td class="fw-semibold" id="r_lines_count"></td><td class="text-end">รวม</td><td class="text-end fw-semibold" id="r_total">0.00</td>
                        </tr></tfoot>
                    </table>
                </div>
                <div class="small text-muted">ใส่จำนวนถุงและเศษ ระบบคิดจำนวนรวมให้ หรือพิมพ์จำนวนรวมเอง · ต้นทุนตั้งต้นมาจากเมนูราคาทุน แก้เป็นราคาซื้อจริงได้</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="btn_save"><i class="ti ti-device-floppy me-1"></i>บันทึกรับเข้า</button>
            </div>
        </div>
    </div>
</div>

@endsection

@section('script')
@include('warehouse._common-js')
@include('warehouse._doc-list-js', ['docSlug' => 'receive-other'])
<script>
    var RECV_WH = {{ \Illuminate\Support\Js::from($warehouses->map(fn ($t, $id) => [$id, $t])->values()) }};
    var RECV_LOC = @json((object) $locations);
    var recvKey = null, recvSaving = false;

    $(function () {
        whDate('#r_date', { maxDate: 'today' });
    });
    // ─────────── ฟอร์ม ───────────
    function recvLocOptions(wh) {
        return '<option value="">- ไม่ระบุ -</option>' + (RECV_LOC[wh] || []).map(function (l) { return '<option value="' + l[0] + '">' + whEsc(l[1]) + '</option>'; }).join('');
    }
    function recvAddLine() {
        // แถวใหม่ใช้คลัง/จุดเก็บเดียวกับแถวล่าสุด (มักรับเข้าที่เดียวกันทั้งใบ)
        var $prev = $('#recvLines tr:last');
        var wh = $prev.find('.l-wh').val() || (RECV_WH.length === 1 ? RECV_WH[0][0] : ''), loc = $prev.find('.l-loc').val() || '';
        var whOpt = '<option value="">- เลือก -</option>' + RECV_WH.map(function (w) { return '<option value="' + w[0] + '">' + whEsc(w[1]) + '</option>'; }).join('');
        var num = function (cls, dec, label) { return '<td><input type="text" inputmode="decimal" class="form-control form-control-sm text-end js-comma ' + cls + '" data-decimals="' + dec + '" aria-label="' + label + '"></td>'; };
        var $tr = $('<tr>' +
            '<td><button type="button" class="btn btn-sm btn-icon btn-label-danger l-del" title="ลบรายการ"><i class="ti ti-x ti-sm"></i></button></td>' +
            '<td><select class="l-item no-enhance" aria-label="สินค้า"></select><div class="small text-muted l-unit"></div></td>' +
            '<td><input type="text" class="form-control form-control-sm l-lot" maxlength="50" aria-label="Lot"></td>' +
            '<td><select class="form-select form-select-sm l-wh" aria-label="คลัง">' + whOpt + '</select></td>' +
            '<td><select class="form-select form-select-sm l-loc" aria-label="จุดเก็บ">' + recvLocOptions(wh) + '</select></td>' +
            num('l-bags', 0, 'ถุง') + num('l-bw', 3, 'กิโลกรัมต่อถุง') + num('l-loose', 3, 'เศษ') + num('l-qty', 3, 'จำนวนรวม') + num('l-cost', 4, 'ต้นทุนต่อหน่วย') +
            '<td class="text-end l-amount">0.00</td></tr>');
        $('#recvLines').append($tr);
        $tr.find('.l-wh').val(wh); $tr.find('.l-loc').val(loc);
        whItemSelect($tr.find('.l-item'), { parent: $('#recvModal .modal-content') });
        recvTotal();
        return $tr;
    }
    function recvTotal() {
        var sum = 0, n = 0;
        $('#recvLines tr').each(function () {
            var a = numVal($(this).find('.l-qty')) * numVal($(this).find('.l-cost')) || 0;
            $(this).find('.l-amount').text(whNum(a, 2));
            sum += a; if ($(this).find('.l-item').val()) n++;
        });
        $('#r_total').text(whNum(sum, 2)); $('#r_lines_count').text(n + ' รายการ');
    }
    function recvCalcQty($tr) {
        var bags = numVal($tr.find('.l-bags')), loose = numVal($tr.find('.l-loose')), bw = numVal($tr.find('.l-bw'));
        // ใส่ถุงแต่ไม่รู้น้ำหนักต่อถุง = คิดไม่ได้ ให้กรอก กก./ถุง ก่อน (ไม่ทิ้งจำนวนถุงเงียบ ๆ)
        var missing = bags > 0 && !(bw > 0);
        $tr.find('.l-bw').toggleClass('is-invalid', missing);
        if (missing) { $tr.find('.l-qty').val(''); return; }
        if (bags === null && loose === null) return;
        $tr.find('.l-qty').val(whNum((bags || 0) * (bw || 0) + (loose || 0)).replace(/^0$/, ''));
    }
    $(document).on('input', '.l-bags, .l-loose, .l-bw', function () { recvCalcQty($(this).closest('tr')); recvTotal(); });
    // พิมพ์จำนวนรวมเอง = ไม่ใช้ค่าจากถุง/เศษแล้ว
    $(document).on('input', '.l-qty', function () { $(this).closest('tr').find('.l-bags, .l-loose').val('').end().find('.l-bw').removeClass('is-invalid'); recvTotal(); });
    $(document).on('input', '.l-cost', recvTotal);
    $(document).on('change', '.l-wh', function () { $(this).closest('tr').find('.l-loc').html(recvLocOptions(this.value)); });
    $(document).on('click', '.l-del', function () {
        $(this).closest('tr').find('.l-item').select2('destroy').end().remove();
        if (!$('#recvLines tr').length) recvAddLine();
        recvTotal();
    });
    $(document).on('click', '#btn_line', function () { recvAddLine().find('.l-item').select2('open'); });
    $(document).on('select2:select', '.l-item', function (e) {
        var $tr = $(this).closest('tr'), id = e.params.data.id;
        $.get("{{ route('warehouse.receive-other.item-info') }}", { id: id }, function (r) {
            if ($tr.find('.l-item').val() != id) return; // เปลี่ยนสินค้าไปแล้วระหว่างรอ
            $tr.find('.l-unit').text('หน่วย: ' + (r.unit || '-'));
            $tr.find('.l-bw').val(r.bag_weight == null ? '' : whNum(r.bag_weight));
            $tr.find('.l-cost').val(r.cost == null ? '' : whNum(r.cost, 4));
            if (r.warehouse_id && $tr.find('.l-wh option[value="' + r.warehouse_id + '"]').length && $tr.find('.l-wh').val() != r.warehouse_id) {
                $tr.find('.l-wh').val(r.warehouse_id).trigger('change');
            }
            recvCalcQty($tr); recvTotal();
        }, 'json').fail(whError);
    });

    $(document).on('click', '#btn_add', function () {
        // กันกดบันทึกซ้ำ: 1 ฟอร์มที่เปิด = 1 key
        recvKey = Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
        $('#r_type, #r_ref, #r_remark').val('');
        document.querySelector('#r_date')._flatpickr.setDate('today');
        $('#recvLines').empty(); recvAddLine();
        $('#recvModal').modal('show');
    });

    $(document).on('click', '#btn_save', function () {
        if (recvSaving) return;
        $('#recvLines tr').removeClass('table-danger');
        // แถวที่ยังไม่ได้กรอกอะไร = แถวเปล่า ข้าม
        var trs = $('#recvLines tr').filter(function () { return $(this).find('.l-item').val() || $(this).find('.l-qty').val() || $(this).find('.l-bags').val(); });
        var lines = trs.map(function () {
            var $t = $(this), n = function (c) { var v = numVal($t.find(c)); return v === null ? '' : v; };
            return { item_id: $t.find('.l-item').val(), lot_no: $t.find('.l-lot').val(), warehouse_id: $t.find('.l-wh').val(), location_id: $t.find('.l-loc').val(),
                qty: n('.l-qty'), bag_weight: n('.l-bw'), unit_cost: n('.l-cost') };
        }).get();
        var $noBw = $('#recvLines .l-bw.is-invalid').first();
        if ($noBw.length) {
            Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: 'มีรายการที่ใส่จำนวนถุงแต่ยังไม่ได้ใส่ กก./ถุง' });
            return;
        }
        var zero = lines.filter(function (l) { return l.unit_cost === 0; }).length;
        var post = function () {
            recvSaving = true; $('#btn_save').prop('disabled', true);
            $.post("{{ route('warehouse.receive-other.store') }}", {
                _token: WH_CSRF, request_key: recvKey, movement_code: $('#r_type').val(), doc_date: $('#r_date').val(),
                ref_no: $('#r_ref').val(), remark: $('#r_remark').val(), lines: JSON.stringify(lines)
            }, function (res) {
                if (res.status != 200) {
                    if (res.row != null) trs.eq(res.row).addClass('table-danger');
                    Swal.fire({ icon: 'warning', title: 'บันทึกไม่ได้', text: res.message });
                    return;
                }
                $('#recvModal').modal('hide'); oTable.draw();
                Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
            }, 'json').fail(whError).always(function () { recvSaving = false; $('#btn_save').prop('disabled', false); });
        };
        if (!zero) { post(); return; }
        Swal.fire({ icon: 'question', title: 'ต้นทุนเป็น 0', text: 'มี ' + zero + ' รายการที่ต้นทุนเป็น 0 มูลค่าสต๊อกจะเป็น 0 ด้วย บันทึกต่อไหม?', showCancelButton: true, confirmButtonText: 'บันทึก', cancelButtonText: 'กลับไปแก้' })
            .then(function (r) { if (r.isConfirmed) post(); });
    });

</script>
@endsection
