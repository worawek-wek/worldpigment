<!doctype html>

<html lang="en" class="light-style layout-navbar-fixed layout-menu-fixed layout-compact" dir="ltr"
    data-theme="theme-default" data-assets-path="assets/" data-template="vertical-menu-template">

<head>
    @include('layout/inc_header')
    <title>ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก | World Pigment</title>
</head>

<style>
    .sm-stat { border: 1px solid #e6e6ea; border-radius: .5rem; padding: .6rem .8rem; height: 100%; }
    .sm-stat .num { font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
    .sm-stat .lbl { font-size: .8rem; color: #6f6b7d; }
    .sm-step { width: 1.8rem; height: 1.8rem; border-radius: 50%; display: inline-flex; align-items: center;
        justify-content: center; background: #7367f0; color: #fff; font-weight: 700; margin-right: .5rem; }
    .sm-result table td, .sm-result table th { font-size: .82rem; }
    .sm-rows { max-height: 420px; overflow: auto; }
    .sm-rows thead th { position: sticky; top: 0; background: #f6f6f8; z-index: 1; }
</style>

<body>
    <div class="layout-wrapper layout-content-navbar">
        <div class="layout-container">

            @include('layout/inc_sidemenu')

            <div class="layout-page">

                @include('layout/inc_topmenu')

                <div class="content-wrapper">

<div class="container-xxl flex-grow-1 container-p-y">

    {{-- ─── หัวหน้า ─── --}}
    <div class="card mb-4">
        <div class="card-body">
            <h3 class="mb-1"><i class="ti ti-database-import text-primary"></i> ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก</h3>
            <p class="text-muted mb-0">
                ย้ายงานผลิตที่ยังไม่เสร็จจากแผนการผลิตเดิม (ตาราง <code>mmtt</code>) เข้าระบบใหม่ (<code>tb_planning</code>)
                — กด <b>ตรวจสอบ</b> ก่อนเสมอ (ไม่เขียนข้อมูล) แล้วค่อยกด <b>ย้ายจริง</b>
            </p>
            <div class="small mt-2">
                ฐานข้อมูล: <code id="st_db">{{ $stats['db'] }}</code>
                @unless ($can_run)
                    <span class="badge bg-label-warning ms-2">ตรวจสอบได้อย่างเดียว — ย้ายจริง/ย้อนกลับ ได้เฉพาะ admin หรือแผนก IT</span>
                @endunless
            </div>
        </div>
    </div>

    {{-- ─── สถานะปัจจุบัน ─── --}}
    <div class="row g-3 mb-4">
        @foreach ([
            'mmtt' => 'งานใน mmtt (ระบบเดิม)',
            'statuses' => 'สถานะ Planning ที่เปิดใช้',
            'prod_methods' => 'วิธีการผลิต/ล้าง ที่เปิดใช้',
            'plannings' => 'งานที่ย้ายมาแล้ว',
            'headers' => 'header ที่ย้ายมาแล้ว',
            'prod_method_rows' => 'วิธีล้างของงานที่ย้ายมา',
            'all_plannings' => 'งานทั้งหมดใน tb_planning',
        ] as $key => $label)
            <div class="col-6 col-md-3 col-xl">
                <div class="sm-stat">
                    <div class="num" id="st_{{ $key }}">{{ number_format($stats[$key]) }}</div>
                    <div class="lbl">{{ $label }}</div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="alert alert-warning small {{ $stats['statuses'] > 1 ? 'd-none' : '' }}" id="st_status_warn">
        <i class="ti ti-alert-triangle me-1"></i>
        ยังแทบไม่มี "สถานะ Planning" — งานที่ย้ายจะได้สถานะว่าง (ตั้งค่าได้ที่เมนู สถานะ Planning แล้วตรวจสอบใหม่)
    </div>

    {{-- ─── ขั้นที่ 1: ย้ายงาน ─── --}}
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="sm-step">1</span>ย้ายงานค้างจาก mmtt</h5></div>
        <div class="card-body">
            <div class="mb-3">
                <div class="fw-semibold small mb-1">กลุ่มงานที่จะย้าย</div>
                @foreach ($groups as $key => $label)
                    <div class="form-check">
                        <input class="form-check-input sm-group" type="checkbox" value="{{ $key }}" id="grp_{{ $key }}"
                            {{ $key !== 'other' ? 'checked' : '' }}>
                        <label class="form-check-label" for="grp_{{ $key }}">{{ $label }}</label>
                    </div>
                @endforeach
            </div>
            <ul class="small text-muted mb-3">
                <li>สถานะ (STU_Now) เทียบชื่อกับสถานะ Planning ของแผนก — ไม่พบ = ปล่อยว่าง</li>
                <li>วิธีล้าง (Remark3) เทียบชื่อกับวิธีการผลิต — ไม่พบ = ข้าม</li>
                <li>ข้ามงานที่มีแผนอยู่แล้ว (ออเดอร์เดียวกัน) หรือเลขที่ใบเบิกซ้ำ — กดซ้ำได้ ไม่สร้างซ้ำ</li>
            </ul>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-label-primary" onclick="smMigrate(false)">
                    <i class="ti ti-search me-1"></i> ตรวจสอบ (ยังไม่ย้าย)
                </button>
                @if ($can_run)
                    <button type="button" class="btn btn-primary" onclick="smMigrate(true)">
                        <i class="ti ti-database-import me-1"></i> ย้ายจริง
                    </button>
                @endif
            </div>
            <div class="sm-result mt-3" id="res_migrate"></div>
        </div>
    </div>

    {{-- ─── ขั้นที่ 2: วิธีล้าง ─── --}}
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0"><span class="sm-step">2</span>เติมวิธีล้าง (Remark3) ให้งานที่ย้ายแล้ว</h5></div>
        <div class="card-body">
            <p class="small text-muted">
                ใช้เมื่อเพิ่มวิธีการผลิตใน master ทีหลัง — เติมให้เฉพาะงานที่ย้ายจาก mmtt ซึ่งยังไม่มีวิธีล้าง
                (การย้ายในขั้นที่ 1 เติมให้อยู่แล้ว)
            </p>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-label-primary" onclick="smProdMethod(false)">
                    <i class="ti ti-search me-1"></i> ตรวจสอบ
                </button>
                @if ($can_run)
                    <button type="button" class="btn btn-primary" onclick="smProdMethod(true)">
                        <i class="ti ti-check me-1"></i> เติมวิธีล้าง
                    </button>
                @endif
            </div>
            <div class="sm-result mt-3" id="res_pm"></div>
        </div>
    </div>

    {{-- ─── ย้อนกลับ ─── --}}
    <div class="card mb-4 border-danger">
        <div class="card-header"><h5 class="mb-0 text-danger"><i class="ti ti-arrow-back-up me-1"></i>ย้อนกลับ (ลบงานที่ย้ายจาก mmtt ทั้งชุด)</h5></div>
        <div class="card-body">
            <p class="small text-muted">
                ลบ header ที่มีหมายเหตุ "{{ \App\Services\MmttMigrationService::HEADER_MARK }}" พร้อมงาน วิธีล้าง การบรรจุ การเข้าคลัง
                และประวัติสถานะ ของงานชุดนี้ — งานที่สร้างจากระบบใหม่ไม่ถูกแตะ · ถ้ามีคำขอ Semi/Pigment ผูกอยู่จะย้อนกลับไม่ได้
            </p>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-label-danger" onclick="smRollback(false)">
                    <i class="ti ti-search me-1"></i> ตรวจสอบ
                </button>
                @if ($can_run)
                    <button type="button" class="btn btn-danger" onclick="smRollback(true)">
                        <i class="ti ti-trash me-1"></i> ย้อนกลับ
                    </button>
                @endif
            </div>
            <div class="sm-result mt-3" id="res_rollback"></div>
        </div>
    </div>

</div>

                    @include('layout/inc_footer')
                    <div class="content-backdrop fade"></div>
                </div>
            </div>
        </div>
        <div class="layout-overlay layout-menu-toggle"></div>
        <div class="drag-target"></div>
    </div>

    @include('layout/inc_js')

<script>
    // ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก (07/12/2569) — mmtt → tb_planning
    var SM_URL = "{{ url($page_url) }}";
    var SM_TOKEN = "{{ csrf_token() }}";

    function smEsc(s) {
        return (s == null ? '' : String(s)).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function smNum(n) { return Number(n || 0).toLocaleString(); }

    function smStats(stats) {
        if (!stats) return;
        $.each(stats, function (k, v) { $('#st_' + k).text(k === 'db' ? v : smNum(v)); });
        $('#st_status_warn').toggleClass('d-none', stats.statuses > 1);
    }

    function smLoading($box) {
        $box.html('<div class="text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>กำลังทำงาน… (อาจใช้เวลาหลายนาที)</div>');
    }

    function smFail($box, xhr) {
        var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'ทำงานไม่สำเร็จ';
        $box.html('<div class="alert alert-danger small mb-0">' + smEsc(msg) + '</div>');
    }

    function smTable(head, rows) {
        var h = '<table class="table table-sm table-bordered mb-2"><thead><tr>';
        head.forEach(function (t) { h += '<th>' + smEsc(t) + '</th>'; });
        h += '</tr></thead><tbody>';
        rows.forEach(function (r) {
            h += '<tr>' + r.map(function (c, i) {
                return '<td' + (i === r.length - 1 && typeof c === 'number' ? ' class="text-end"' : '') + '>' + smEsc(c) + '</td>';
            }).join('') + '</tr>';
        });
        return h + '</tbody></table>';
    }

    function smHeadline(res, doneText) {
        var h = res.execute
            ? '<div class="alert alert-success small py-2"><i class="ti ti-check me-1"></i>' + smEsc(res.message || doneText) + '</div>'
            : '<div class="alert alert-info small py-2"><i class="ti ti-info-circle me-1"></i>ผลตรวจสอบ — ยังไม่ได้เขียนข้อมูล</div>';
        if (res.csv) h += '<a class="btn btn-sm btn-label-secondary mb-2" href="' + SM_URL + '/csv/' + encodeURIComponent(res.csv) + '">'
            + '<i class="ti ti-download me-1"></i>ดาวน์โหลดรายละเอียด (CSV)</a>';
        return h;
    }

    function smUnmatched(title, list) {
        if (!list || !list.length) return '';
        return '<div class="fw-semibold small mt-2">' + smEsc(title) + ' (' + list.length + ' ค่า)</div>'
            + smTable(['แผนก · ค่า', 'แถว'], list.map(function (u) { return [u.name, u.count]; }));
    }

    function smConfirm(title, html, confirmText, cb) {
        Swal.fire({
            title: title, html: html, icon: 'warning', showCancelButton: true,
            confirmButtonText: confirmText, cancelButtonText: 'ยกเลิก',
            customClass: { confirmButton: 'btn btn-danger me-2', cancelButton: 'btn btn-label-secondary' }, buttonsStyling: false
        }).then(function (r) { if (r.isConfirmed) cb(); });
    }

    // ─── ขั้นที่ 1 ───
    function smMigrate(execute) {
        var groups = $('.sm-group:checked').map(function () { return this.value; }).get();
        if (!groups.length) { Swal.fire('กรุณาเลือกกลุ่มงาน', '', 'warning'); return; }
        var run = function () {
            var $box = $('#res_migrate'); smLoading($box);
            $.post(SM_URL + '/migrate', { _token: SM_TOKEN, execute: execute ? 1 : 0, groups: groups })
                .done(function (res) {
                    var h = smHeadline(res, 'ย้ายแล้ว');
                    h += smTable(['กลุ่ม', 'ผล', 'แถว'], res.summary.map(function (s) { return [s.group, s.action, s.count]; }));
                    h += smUnmatched('สถานะ (STU_Now) ที่ไม่มีในสถานะ Planning — จะได้สถานะว่าง', res.unmatched_status);
                    h += smUnmatched('วิธีล้าง (Remark3) ที่ไม่มีในวิธีการผลิต — ข้าม', res.unmatched_pm);
                    h += '<div class="fw-semibold small mt-2">รายแถว (' + res.rows.length + ')</div><div class="sm-rows">'
                        + smTable(['ผล', 'กลุ่ม', 'แผนก', 'Orderno', 'เลขที่ใบเบิก', 'รหัสสินค้า', 'Lot', 'เครื่อง', 'STU_Now', 'หมายเหตุ'],
                            res.rows.map(function (r) {
                                return [r.action, r.group, r.company, r.orderno, r.red_bill_code, r.itemno, r.lot, r.machine_no, r.stu_now, r.notes];
                            })) + '</div>';
                    $box.html(h); smStats(res.stats);
                })
                .fail(function (xhr) { smFail($box, xhr); });
        };
        if (!execute) return run();
        smConfirm('ย้ายงานจาก mmtt เข้าระบบใหม่?',
            'จะสร้างแผนการผลิตใน <b>' + smEsc($('#st_db').text()) + '</b><br>ควรกด "ตรวจสอบ" ก่อน — ย้อนกลับได้ที่ส่วนท้ายหน้า',
            'ย้ายจริง', run);
    }

    // ─── ขั้นที่ 2 ───
    function smProdMethod(execute) {
        var run = function () {
            var $box = $('#res_pm'); smLoading($box);
            $.post(SM_URL + '/prod-method', { _token: SM_TOKEN, execute: execute ? 1 : 0 })
                .done(function (res) {
                    var h = smHeadline(res, 'เพิ่มวิธีล้างแล้ว');
                    h += smTable(['ผล', 'แถว'], res.summary.map(function (s) { return [s.action, s.count]; }));
                    h += smUnmatched('วิธีล้างที่ไม่มีในวิธีการผลิต', res.unmatched_pm);
                    $box.html(h); smStats(res.stats);
                })
                .fail(function (xhr) { smFail($box, xhr); });
        };
        if (!execute) return run();
        smConfirm('เติมวิธีล้างให้งานที่ย้ายแล้ว?', 'เฉพาะงานที่ยังไม่มีวิธีล้าง', 'เติมวิธีล้าง', run);
    }

    // ─── ย้อนกลับ ───
    function smRollback(execute) {
        var show = function (res, $box) {
            var rows = Object.keys(res.counts).map(function (t) { return [t, res.counts[t]]; });
            var cls = !res.ok ? 'danger' : (res.execute ? 'success' : 'info');
            $box.html('<div class="alert alert-' + cls + ' small py-2">' + smEsc(res.message) + '</div>'
                + smTable([res.execute ? 'ตาราง (ลบแล้ว)' : 'ตาราง (จะถูกลบ)', 'แถว'], rows));
            smStats(res.stats);
        };
        var run = function () {
            var $box = $('#res_rollback'); smLoading($box);
            $.post(SM_URL + '/rollback', { _token: SM_TOKEN, execute: execute ? 1 : 0 })
                .done(function (res) { show(res, $box); })
                .fail(function (xhr) { xhr.responseJSON && xhr.responseJSON.counts ? show(xhr.responseJSON, $box) : smFail($box, xhr); });
        };
        if (!execute) return run();
        smConfirm('ลบงานที่ย้ายจาก mmtt ทั้งชุด?',
            'ลบ <b>' + smEsc($('#st_plannings').text()) + '</b> งาน พร้อมข้อมูลที่ผู้ใช้บันทึกเพิ่มในงานเหล่านี้ (บรรจุ / เข้าคลัง / ประวัติสถานะ)<br>'
            + '<span class="text-danger">กู้คืนไม่ได้</span>',
            'ลบทั้งชุด', run);
    }
</script>

</body>

</html>
