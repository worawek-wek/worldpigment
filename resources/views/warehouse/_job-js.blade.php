{{-- ช่องเลือกงานผลิต ใช้ร่วมหน้าเบิก / คืน (22/12/2569) — ต้องส่ง $slug --}}
<script>
    function whJobSelect($el, parent) {
        $el.select2({
            width: '100%', placeholder: 'พิมพ์เลขที่ใบเบิก / รหัสสินค้า / Lot / Order', dropdownParent: parent,
            language: { searching: function () { return 'กำลังค้นหา...'; }, noResults: function () { return 'ไม่พบงานผลิต'; }, loadingMore: function () { return 'โหลดเพิ่ม...'; }, errorLoading: function () { return 'โหลดไม่สำเร็จ'; } },
            ajax: { url: "{{ route('warehouse.' . $slug . '.jobs') }}", dataType: 'json', delay: 300, data: function (p) { return { q: p.term || '', page: p.page || 1 }; } }
        });
    }
    function whJobInfo(j) {
        return 'สินค้า <strong>' + whEsc(j.itemno || '-') + '</strong> · Lot ' + whEsc(j.lot || '-') + ' · น้ำหนัก TP ' + whNum(j.weight) + ' กก.' + (j.machine ? ' · เครื่อง ' + whEsc(j.machine) : '') +
            (j.ended ? ' <span class="badge bg-label-warning">จบงานแล้ว</span>' : '');
    }
</script>
