{{-- ตัวช่วย JS/CSS ที่หน้าคลังสินค้าใช้ร่วมกัน (22/12/2569) — include ใน section('script') ก่อน script ของหน้า --}}
<script>
    var WH_CSRF = "{{ csrf_token() }}";

    function whEsc(v) { return $('<i>').text(v == null ? '' : v).html().replace(/"/g, '&quot;'); }
    function whNum(v, d) { return Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: d == null ? 0 : d, maximumFractionDigits: d == null ? 3 : d }); }
    function whError(xhr) {
        Swal.fire({ icon: 'error', title: 'ผิดพลาด', text: (xhr && xhr.responseJSON && xhr.responseJSON.message) || 'เกิดข้อผิดพลาด กรุณาลองใหม่' });
    }
    function whDate(sel, extra) {
        return flatpickr(sel, $.extend({ dateFormat: 'd/m/Y', allowInput: true, disableMobile: true }, extra || {}));
    }
    // ช่องเลือกสินค้าจากทะเบียน (ค้นที่ server)
    function whItemSelect($el, opt) {
        opt = opt || {};
        $el.select2({
            width: '100%', placeholder: 'พิมพ์รหัสหรือชื่อ', allowClear: !!opt.allowClear, dropdownParent: opt.parent || $(document.body),
            language: { searching: function () { return 'กำลังค้นหา...'; }, noResults: function () { return 'ไม่พบในทะเบียนสินค้า'; }, loadingMore: function () { return 'โหลดเพิ่ม...'; }, errorLoading: function () { return 'โหลดไม่สำเร็จ'; } },
            ajax: {
                url: "{{ route('whlookup.items') }}", dataType: 'json', delay: 300,
                data: function (p) { return { q: p.term || '', page: p.page || 1, all: opt.all ? 1 : '' }; },
                processResults: function (r) { return r; }
            }
        });
    }
    // เปิด select2 แล้วพิมพ์ได้เลย
    $(document).on('select2:open', function () {
        setTimeout(function () { var f = document.querySelector('.select2-container--open .select2-search__field'); if (f) f.focus(); }, 0);
    });
</script>
<style>
    .modalHeadDecor .modal-header { padding: 0; }
    .modalHeadDecor .modal-title { color: white; background-color: #54BAB9; position: relative; }
    .modalHeadDecor .modal-title::after { position: absolute; top: 0; content: ''; }
    .flatpickr-calendar { z-index: 1092; } /* ให้อยู่เหนือ modal */
</style>
