{{-- ทะเบียนสินค้า / วัตถุดิบ: เติมฟอร์มจากรหัส + หน้าต่างดึงรหัสจากตารางเดิม — 22/12/2569
     include ท้าย section('script') ของ warehouse/setting/index (ใช้ whError / WH_CSRF / oTable จากหน้านั้น) --}}
<div class="modal fade modalHeadDecor" id="itemImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ti ti-database-import me-1"></i>ดึงรหัสจากตารางเดิม</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row gx-3 gy-2 align-items-end mb-2">
                    <div class="col-md-6">
                        <label class="form-label" for="ii_source">ที่มาของรหัส</label>
                        <select id="ii_source" class="form-select">
                            @foreach ($sources as $k => $label)
                                <option value="{{ $k }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="ii_prefix">รหัสขึ้นต้นด้วย</label>
                        <input type="text" id="ii_prefix" class="form-control" maxlength="17">
                    </div>
                    <div class="col-md-3">
                        <button type="button" class="btn btn-primary w-100" id="ii_search"><i class="ti ti-search me-1"></i>ค้นหา</button>
                    </div>
                </div>
                <div id="ii_summary" class="small text-muted mb-2">แสดงเฉพาะรหัสที่ยังไม่อยู่ในทะเบียน เลือกแล้วกดนำเข้า ข้อมูลตารางเดิมไม่ถูกแก้</div>
                <div id="ii_result" class="d-none">
                    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                        <button type="button" class="btn btn-sm btn-label-primary" id="ii_all">เลือกทั้งหมดที่แสดงผล</button>
                        <button type="button" class="btn btn-sm btn-label-secondary" id="ii_none">ล้างที่เลือก</button>
                        <div class="ms-auto d-flex align-items-center gap-2">
                            <label for="ii_type" class="small text-nowrap">ตั้งประเภทให้ที่เลือก</label>
                            <select id="ii_type" class="form-select form-select-sm">
                                <option value="">ตามที่ระบบแนะนำ</option>
                                @foreach ($types as $k => $label)
                                    <option value="{{ $k }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <table id="ii_table" class="table table-sm table-hover w-100">
                        <thead class="table-light">
                            <tr><th style="width:40px"></th><th>รหัส</th><th>ชื่อ</th><th>ประเภทที่แนะนำ</th><th class="text-end">กก./ถุง</th><th class="text-end">ราคาทุน</th></tr>
                        </thead>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ปิด</button>
                <button type="button" class="btn btn-primary" id="ii_save" disabled>นำเข้าที่เลือก (<span id="ii_count">0</span>)</button>
            </div>
        </div>
    </div>
</div>

<script>
    var II_TYPES = @json($types);
    var iiTable = null, iiPicked = {}, iiQuery = null;

    function iiEsc(v) { return $('<i>').text(v == null ? '' : v).html(); }
    // key นำหน้าด้วย # กันรหัสตัวเลขล้วนถูกเรียงใหม่เป็น index
    function iiSync() {
        var n = Object.keys(iiPicked).length;
        $('#ii_count').text(n.toLocaleString());
        $('#ii_save').prop('disabled', n === 0);
    }
    function iiPaint() {
        $('#ii_table .ii-check').each(function () { this.checked = !!iiPicked['#' + $(this).attr('data-code')]; });
        iiSync();
    }
    function iiClear() {
        iiPicked = {}; iiQuery = null;
        if (iiTable) { iiTable.clear().draw(); }
        $('#ii_result').addClass('d-none');
        iiSync();
    }

    $(document).on('click', '#btn_item_import', function () { $('#itemImportModal').modal('show'); });
    // เปลี่ยนเงื่อนไข = รายการเดิมใช้ไม่ได้แล้ว
    $(document).on('change', '#ii_source', iiClear);
    $(document).on('input', '#ii_prefix', iiClear);
    $(document).on('keydown', '#ii_prefix', function (e) { if (e.key === 'Enter') { e.preventDefault(); iiSearch(); } });
    $(document).on('click', '#ii_search', iiSearch);

    function iiSearch() {
        var q = { source: $('#ii_source').val(), prefix: $.trim($('#ii_prefix').val()) };
        iiClear();
        $('#ii_search').prop('disabled', true);
        $('#ii_summary').text('กำลังค้นหา...');
        $.get("{{ route('warehouse.setting-item.import-list') }}", q, function (res) {
            if (res.status != 200) { $('#ii_summary').html('<span class="text-danger">' + iiEsc(res.message) + '</span>'); return; }
            iiQuery = q;
            var text = 'ยังไม่อยู่ในทะเบียน ' + res.total.toLocaleString() + ' รหัส · มีแล้ว ' + res.existing.toLocaleString() + ' รหัส';
            if (res.total > res.limit) { text += ' · แสดง ' + res.limit.toLocaleString() + ' รหัสแรก ระบุรหัสขึ้นต้นเพื่อให้แคบลง'; }
            $('#ii_summary').text(text);
            $('#ii_result').toggleClass('d-none', !res.items.length);
            if (!iiTable) {
                iiTable = $('#ii_table').DataTable({
                    data: [], deferRender: true, pageLength: 25, order: [], autoWidth: false,
                    columns: [
                        { data: 'code', orderable: false, searchable: false, render: function (v) { return '<input type="checkbox" class="form-check-input ii-check" data-code="' + iiEsc(v).replace(/"/g, '&quot;') + '">'; } },
                        { data: 'code', render: function (v, t) { return t === 'display' ? iiEsc(v) : v; } },
                        { data: 'name', render: function (v, t) { return t === 'display' ? iiEsc(v) : v; } },
                        { data: 'item_type', render: function (v) { return iiEsc(II_TYPES[v] || v); } },
                        { data: 'bag_weight', className: 'text-end', render: function (v, t) { return t === 'display' ? (v == null ? '-' : v) : (v == null ? -1 : v); } },
                        { data: 'cost', className: 'text-end', render: function (v, t) { return t === 'display' ? (v == null ? '-' : v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : (v == null ? -1 : v); } }
                    ],
                    drawCallback: iiPaint
                });
            }
            iiTable.search('').rows.add(res.items).draw();
        }, 'json').fail(function (xhr) { $('#ii_summary').text(''); whError(xhr); })
          .always(function () { $('#ii_search').prop('disabled', false); });
    }

    $(document).on('change', '.ii-check', function () {
        var row = iiTable.row($(this).closest('tr')).data();
        if (this.checked) { iiPicked['#' + row.code] = row; } else { delete iiPicked['#' + row.code]; }
        iiSync();
    });
    // ทุกหน้าของผลที่กรองด้วยช่อง Search ในตาราง
    $(document).on('click', '#ii_all', function () {
        iiTable.rows({ search: 'applied' }).data().each(function (r) { iiPicked['#' + r.code] = r; });
        iiPaint();
    });
    $(document).on('click', '#ii_none', function () { iiPicked = {}; iiPaint(); });

    $(document).on('click', '#ii_save', function () {
        var type = $('#ii_type').val();
        var items = Object.keys(iiPicked).map(function (k) { return { code: iiPicked[k].code, type: type || iiPicked[k].item_type }; });
        Swal.fire({
            title: 'นำเข้า ' + items.length.toLocaleString() + ' รหัส?', text: 'เพิ่มเข้าทะเบียนคลังสินค้า หน่วยหลักเป็นกิโลกรัม แก้ไขทีหลังได้', icon: 'question',
            showCancelButton: true, confirmButtonText: 'นำเข้า', cancelButtonText: 'ยกเลิก'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $('#ii_save').prop('disabled', true);
            $.post("{{ route('warehouse.setting-item.import') }}", $.extend({ _token: WH_CSRF, items: JSON.stringify(items) }, iiQuery), function (res) {
                if (res.status != 200) { Swal.fire({ icon: 'warning', title: 'นำเข้าไม่ได้', text: res.message || '' }); return; }
                oTable.draw(false);
                $('#itemImportModal').modal('hide');
                iiClear();
                $('#ii_summary').text('');
                Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
            }, 'json').fail(whError).always(iiSync);
        });
    });

    // ── ฟอร์มเพิ่ม: พิมพ์รหัสแล้วเติมชื่อ / น้ำหนักต่อถุง / ราคาทุน (ไม่ทับค่าที่ผู้ใช้แก้เอง) ──
    var itemLookupTimer = null, itemLookupSeq = 0;
    $(document).on('input', '#wh_code[data-lookup]', function () {
        clearTimeout(itemLookupTimer);
        var code = $.trim(this.value), seq = ++itemLookupSeq;
        itemLookupTimer = setTimeout(function () {
            $.get("{{ route('warehouse.setting-item.lookup') }}", { code: code }, function (res) {
                if (seq !== itemLookupSeq) return;
                [['#wh_name', res.found ? res.name : ''], ['#wh_bag', res.bag_weight == null ? '' : String(res.bag_weight)]].forEach(function (p) {
                    var $f = $(p[0]);
                    if ($f.val() === '' || $f.val() === $f.data('autofill')) { $f.val(p[1]).data('autofill', p[1]); }
                });
                $('#wh_cost').text(res.cost == null ? '-' : res.cost.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                $('#wh_code_msg').attr('class', res.exists ? 'text-danger' : 'text-muted')
                    .text(!code ? '' : res.exists ? 'รหัสนี้มีในทะเบียนแล้ว' : res.found ? 'พบในตารางเดิม' : 'ไม่พบในตารางเดิม — เพิ่มเป็นรหัสใหม่ได้');
            }, 'json');
        }, 400);
    });
</script>
