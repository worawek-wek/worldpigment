{{-- ═══════════════════════════════════════════════════════════════
     อนุมัติการเลื่อนกำหนดส่ง (21/12/2569 ตามที่ผู้ใช้สั่ง) — ปุ่ม "อนุมัติการเลื่อน" แถวบนของหน้า /order
     ใบเลื่อนที่เกิน 2 ครั้ง / เกิน 1 เดือน (tb_order_change.status = pending)
     OrderChangeController::pending() / approve() — อนุมัติ = เปลี่ยน suborder.senddate ตอนนั้น
     กรอกรหัสพนักงานทุกครั้ง · ไม่อนุมัติต้องระบุเหตุผล
     ═══════════════════════════════════════════════════════════════ --}}
<style>
    #orderChangeApprovalModal .oca-doc { border: 1px solid #f3d9a4; border-radius: .75rem; background: #fffcf5; padding: .85rem 1rem; margin-bottom: .75rem; }
    #orderChangeApprovalModal .oca-head { display: flex; flex-wrap: wrap; align-items: center; gap: .25rem .75rem; margin-bottom: .4rem; }
    #orderChangeApprovalModal .oca-no { font-weight: 600; font-size: 1rem; }
    #orderChangeApprovalModal .oca-meta { font-size: .8125rem; color: #6f6b7d; }
    #orderChangeApprovalModal .oca-why { font-size: .8125rem; color: #b76e00; margin-top: .3rem; }
    #orderChangeApprovalModal table td, #orderChangeApprovalModal table th { white-space: nowrap; vertical-align: middle; font-size: .8125rem; }
</style>

<div class="modal modalHeadDecor fade" id="orderChangeApprovalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">อนุมัติการเลื่อนกำหนดส่ง</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-3">
                    <i class="ti ti-info-circle me-1"></i>ใบเลื่อนกำหนดส่งที่เกิน {{ \App\Models\OrderChange::FREE_POSTPONES }} ครั้งต่อรายการ
                    หรือเลื่อนเกิน {{ \App\Models\OrderChange::MAX_POSTPONE_MONTHS }} เดือนจากกำหนดส่งปัจจุบัน — อนุมัติแล้วกำหนดส่งเปลี่ยนทันที
                </div>
                <div id="ocaList"><div class="text-center text-muted py-4">กำลังโหลด...</div></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" onclick="ocaLoadQueue(true)"><i class="ti ti-refresh me-1"></i>Refresh</button>
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<script>
    // ⚠ include ก่อน layout/inc_js — เรียก jQuery / helper ของหน้า (fmtDate, fmtDateTime, fmtNum, escHtml, loadData) ตอนถูกเรียกเท่านั้น
    var OCA_PENDING_URL = "{{ route('order.change.pending') }}";
    var OCA_APPROVE_URL = "{{ route('order.change.approve') }}";
    var OCA_DOCS = [];

    function orderChangeApprovalOpen(){
        $('#ocaList').html('<div class="text-center text-muted py-4">กำลังโหลด...</div>');
        $('#orderChangeApprovalModal').modal('show');
        ocaLoadQueue(true);
    }

    // โหลดคิว — render = วาดรายการในหน้าต่างด้วย (ไม่ส่ง = อัปเดตแค่ badge)
    function ocaLoadQueue(render){
        $.getJSON(OCA_PENDING_URL, function(res){
            OCA_DOCS = res.docs || [];
            var $b = $('#ocaQueueBadge');
            if (OCA_DOCS.length) $b.text(OCA_DOCS.length).removeClass('d-none'); else $b.addClass('d-none');
            if (render) ocaRender(res.not_ready);
        }).fail(function(){
            if (render) $('#ocaList').html('<div class="text-center text-danger py-4">โหลดข้อมูลไม่สำเร็จ — กรุณาลองใหม่อีกครั้ง</div>');
        });
    }

    function ocaRender(notReady){
        if (notReady){
            $('#ocaList').html('<div class="alert alert-warning mb-0">ระบบอนุมัติการเลื่อนยังไม่พร้อม — ยังไม่ได้รัน migration (2026_12_21_110000)</div>');
            return;
        }
        if (!OCA_DOCS.length){
            $('#ocaList').html('<div class="text-center text-muted py-4"><i class="ti ti-circle-check me-1"></i>ไม่มีใบเลื่อนที่รออนุมัติ</div>');
            return;
        }
        $('#ocaList').html(OCA_DOCS.map(function(d){
            var rows = d.lines.map(function(l){
                return '<tr>'
                    + '<td>' + escHtml(l.Itemno || ('Runno ' + l.runno)) + '</td>'
                    + '<td>' + escHtml(l.Lotno || '') + '</td>'
                    + '<td class="text-end">' + fmtNum(l.Stock, 2) + '</td>'
                    + '<td class="text-end">' + fmtNum(l.Production, 2) + '</td>'
                    + '<td class="text-center">' + (fmtDate(l.cur_senddate || l.old_senddate) || '-') + '</td>'
                    + '<td class="text-center fw-semibold text-primary">' + (fmtDate(l.new_senddate) || '-') + '</td>'
                    + '<td class="text-warning">' + escHtml(l.remark || '') + '</td>'
                    + '</tr>';
            }).join('');
            return '<div class="oca-doc">'
                + '<div class="oca-head">'
                +   '<span class="oca-no">ใบเลื่อน ' + escHtml(d.change_no) + '</span>'
                +   '<span class="badge bg-label-primary">ใบสั่ง ' + escHtml(d.orderno || '') + '</span>'
                +   (d.Company ? '<span class="badge bg-label-secondary">' + escHtml(d.Company) + '</span>' : '')
                +   '<span class="oca-meta">' + escHtml((d.Custno || '') + ' ' + (d.custname || '')) + '</span>'
                +   '<span class="ms-auto d-flex gap-2">'
                +     '<button type="button" class="btn btn-sm btn-success" onclick="ocaDecide(' + d.id + ', \'approve\')"><i class="ti ti-check me-1"></i>อนุมัติ</button>'
                +     '<button type="button" class="btn btn-sm btn-label-danger" onclick="ocaDecide(' + d.id + ', \'reject\')"><i class="ti ti-x me-1"></i>ไม่อนุมัติ</button>'
                +   '</span>'
                + '</div>'
                + '<div class="oca-meta">ผู้ขอ ' + escHtml(d.created_by_name || '-') + ' · ' + (fmtDateTime(d.created_at) || '-') + '</div>'
                + (d.reason ? '<div class="oca-meta"><i class="ti ti-message me-1"></i>เหตุผลที่ขอเลื่อน: ' + escHtml(d.reason) + '</div>' : '')
                + (d.approval_reason ? '<div class="oca-why"><i class="ti ti-alert-triangle me-1"></i>ต้องอนุมัติเพราะ: ' + escHtml(d.approval_reason) + '</div>' : '')
                + '<div class="table-responsive mt-2"><table class="table table-sm table-bordered mb-0 bg-white">'
                +   '<thead class="table-light"><tr><th>รหัสสินค้า</th><th>Lotno.</th><th class="text-end">S</th><th class="text-end">P</th>'
                +   '<th class="text-center">กำหนดส่งปัจจุบัน</th><th class="text-center">ขอเลื่อนเป็น</th><th>เหตุที่ต้องอนุมัติ</th></tr></thead>'
                +   '<tbody>' + rows + '</tbody></table></div>'
                + '</div>';
        }).join(''));
    }

    function ocaDecide(id, decision){
        var d = OCA_DOCS.filter(function(x){ return x.id === id; })[0] || {};
        var approve = decision === 'approve';
        Swal.fire({
            icon: approve ? 'question' : 'warning',
            title: approve ? 'อนุมัติการเลื่อนนี้?' : 'ไม่อนุมัติการเลื่อนนี้?',
            html: '<div class="text-start small mb-2">ใบเลื่อน <b>' + escHtml(d.change_no || '') + '</b> · ใบสั่ง ' + escHtml(d.orderno || '')
                + (approve ? '<br>กำหนดส่งของรายการจะเปลี่ยนทันที' : '<br>กำหนดส่งคงเดิม') + '</div>'
                + '<input id="oca_empno" class="swal2-input" placeholder="รหัสพนักงาน" maxlength="4" autocomplete="off" style="margin:.5rem auto">'
                + '<textarea id="oca_remark" class="swal2-textarea" placeholder="' + (approve ? 'หมายเหตุ (ไม่บังคับ)' : 'เหตุผลที่ไม่อนุมัติ *') + '" style="margin:.5rem auto"></textarea>',
            showCancelButton: true,
            confirmButtonText: approve ? 'อนุมัติ' : 'ไม่อนุมัติ',
            cancelButtonText: 'ยกเลิก',
            confirmButtonColor: approve ? '#28c76f' : '#ea5455',
            target: '#orderChangeApprovalModal',
            heightAuto: false,
            focusConfirm: false,
            didOpen: function(){ $('#oca_empno').trigger('focus'); },
            preConfirm: function(){
                var empno = ($('#oca_empno').val() || '').trim();
                var remark = ($('#oca_remark').val() || '').trim();
                if (!empno){ Swal.showValidationMessage('กรุณากรอกรหัสพนักงาน'); return false; }
                if (!approve && !remark){ Swal.showValidationMessage('กรุณาระบุเหตุผลที่ไม่อนุมัติ'); return false; }
                return $.post(OCA_APPROVE_URL, {_token: '{{ csrf_token() }}', change_id: id, decision: decision, empno: empno, remark: remark})
                    .then(function(res){ return res; }, function(xhr){
                        Swal.showValidationMessage((xhr.responseJSON && xhr.responseJSON.message) || 'บันทึกไม่สำเร็จ');
                        return false;
                    });
            }
        }).then(function(r){
            if (!r.isConfirmed || !r.value) return;
            Swal.fire({icon: 'success', title: r.value.message, toast: true, position: 'top-end', timer: 2500, showConfirmButton: false});
            ocaLoadQueue(true);
            if (typeof loadData === 'function') loadData(page);
            if (typeof OC !== 'undefined' && OC.orderno && OC.orderno === d.orderno && $('#orderChangeModal').hasClass('show')) ocLoad(OC.orderno);
        });
    }

    document.addEventListener('DOMContentLoaded', function(){ ocaLoadQueue(false); });
</script>
