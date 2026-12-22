{{-- JS ของ _doc-list: ตาราง / ตัวกรอง / ดูรายละเอียด / ยกเลิก — ต้องมี $docSlug (slug ของหน้า) · ยกเลิกแล้วยิง event 'whdoc:voided' ที่ document --}}
<script>
    var oTable;
    $(function () {
        oTable = $('#docTable').DataTable({
            processing: true, serverSide: true, searching: false, lengthChange: false, order: [],
            ajax: {
                url: "{{ route('warehouse.' . $docSlug . '.datatable') }}",
                data: function (d) {
                    d.search = $('#f_search').val(); d.movement_code = $('#f_type').val(); d.status = $('#f_status').val();
                    d.date_from = $('#f_from').val(); d.date_to = $('#f_to').val();
                }
            },
            columns: [
                { data: 'btnaction', orderable: false, className: 'text-center' }, { data: 'doc_no', name: 'd.doc_no' },
                { data: 'doc_date', name: 'd.doc_date' }, { data: 'type_name', name: 't.name' }, { data: 'ref_no', name: 'ref_no' },
                { data: 'line_count', name: 'line_count', className: 'text-center' }, { data: 'amount', name: 'amount', className: 'text-end' },
                { data: 'status_label', name: 'd.status', className: 'text-center' }, { data: 'created_by_name', name: 'd.created_by_name', defaultContent: '-' }
            ]
        });
        whDate('#f_from'); whDate('#f_to');
    });
    var fTimer = null;
    $(document).on('input', '#f_search', function () { clearTimeout(fTimer); fTimer = setTimeout(function () { oTable.draw(); }, 400); });
    $(document).on('change', '#f_type, #f_status, #f_from, #f_to', function () { oTable.draw(); });

    // ─────────── ดู / ยกเลิก ───────────
    $(document).on('click', '.btn_view', function () {
        $.get("{{ route('warehouse.' . $docSlug . '.show') }}", { id: $(this).data('id') }, function (res) {
            $('#viewBody').html(res.data); $('#viewModal').modal('show');
        }, 'json').fail(whError);
    });
    $(document).on('click', '#btn_void', function () {
        var id = $(this).data('id'), no = $(this).data('no');
        Swal.fire({
            target: document.getElementById('viewModal'), heightAuto: false, icon: 'warning', title: 'ยกเลิก ' + no + '?',
            text: @json($labels['void']), input: 'text', inputLabel: 'เหตุผลที่ยกเลิก', inputAttributes: { maxlength: 255 },
            inputValidator: function (v) { return $.trim(v) ? null : 'กรุณาระบุเหตุผล'; },
            showCancelButton: true, confirmButtonText: 'ยกเลิกเอกสาร', cancelButtonText: 'ปิด', confirmButtonColor: '#d33'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            $.post("{{ route('warehouse.' . $docSlug . '.void') }}", { _token: WH_CSRF, id: id, reason: r.value }, function (res) {
                if (res.status != 200) { Swal.fire({ icon: 'warning', title: 'ยกเลิกไม่ได้', text: res.message }); return; }
                $('#viewModal').modal('hide'); oTable.draw(false); $(document).trigger('whdoc:voided');
                Swal.fire({ icon: 'success', title: 'สำเร็จ', text: res.message });
            }, 'json').fail(whError);
        });
    });
</script>
