{{-- เลือกใบสั่งซื้อ + ตารางรายการ ใช้ร่วมหน้าจอง / จ่ายสินค้าออก (22/12/2569) — ต้องส่ง $slug --}}
<script>
    function whOrderSelect($el, parent) {
        $el.select2({
            width: '100%', placeholder: 'พิมพ์เลขที่ใบสั่งซื้อ / ลูกค้า / PO / รหัสสินค้า', dropdownParent: parent,
            language: { searching: function () { return 'กำลังค้นหา...'; }, noResults: function () { return 'ไม่พบใบสั่งซื้อ'; }, loadingMore: function () { return 'โหลดเพิ่ม...'; }, errorLoading: function () { return 'โหลดไม่สำเร็จ'; } },
            ajax: { url: "{{ route('warehouse.' . $slug . '.orders') }}", dataType: 'json', delay: 300, data: function (p) { return { q: p.term || '', page: p.page || 1 }; } }
        });
    }
    function whOrderInfo(o) {
        return '<div class="border rounded p-2"><strong>' + whEsc(o.no) + '</strong> · ' + whEsc(o.cust) + (o.po ? ' · PO ' + whEsc(o.po) : '') + (o.dv ? ' · ส่งที่ ' + whEsc(o.dv) : '') +
            (o.approved ? '' : ' <span class="badge bg-label-warning">ใบสั่งซื้อยังไม่อนุมัติ</span>') + '</div>';
    }
    function whLotText(s) { return whEsc((s.lot || 'ไม่มี Lot') + (s.grade ? ' เกรด ' + s.grade : '')) + ' (' + whNum(s.qty) + ')'; }
    function whLineHead(l) {
        return '<strong>' + whEsc(l.code) + '</strong>' + (l.name && l.name !== l.code ? ' ' + whEsc(l.name) : '') +
            '<div class="small text-muted">' + (l.lot ? 'Lot ในใบสั่ง ' + whEsc(l.lot) + ' · ' : '') + (l.due ? 'กำหนดส่ง ' + l.due : '') + '</div>' +
            (l.sent ? '<div class="small text-warning">หน้า Order ลงว่าส่งแล้ว ' + whEsc(l.sent) + '</div>' : '') + (l.item_id ? '' : '<div class="small text-danger">ยังไม่มีในทะเบียนสินค้า</div>');
    }
    // จำนวนที่ยังต้องทำ แต่ไม่เกินของที่มี
    function whRemain(want, have) { return Math.max(0, Math.min(+want.toFixed(3), +have.toFixed(3))); }
</script>
