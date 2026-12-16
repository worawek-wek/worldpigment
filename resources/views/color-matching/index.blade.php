<!doctype html>

<html lang="en" class="light-style layout-navbar-fixed layout-menu-fixed layout-compact" dir="ltr"
    data-theme="theme-default" data-assets-path="assets/" data-template="vertical-menu-template">

<head>
    @include('layout/inc_header')
    <title>Dashboard - CRM | Vuexy - Bootstrap Admin Template</title>

</head>
<style>
.modalHeadDecor .modal-header {
    padding: 0;
}

.modalHeadDecor .modal-title {
    padding: 1.25rem 1.5rem 1.25rem;
    color: white;
    background-color: #54BAB9;
    position: relative;
}

.modalHeadDecor .modal-title::after {
    position: absolute;
    top: 0;
    right: -65px;
    content: '';
    width: 0;
    height: 0;
    border-top: 65px solid #54BAB9;
    border-right: 65px solid transparent;
}

/* ─── Theme override: ฟอร์มใบส่ง ต.ย. (SD) ใช้ theme ม่วง ─── */
#sampleDeliveryModal .modal-title {
    background-color: #6c5ce7;
}
#sampleDeliveryModal .modal-title::after {
    border-top-color: #6c5ce7;
}

/* ─── ปุ่มเปิด modal: สีตาม theme แต่ละฟอร์ม ─── */
.btn-theme-cm {
    background-color: #54BAB9;
    border-color: #54BAB9;
    color: #fff;
}
.btn-theme-cm:hover,
.btn-theme-cm:focus,
.btn-theme-cm:active {
    background-color: #429a99;
    border-color: #429a99;
    color: #fff;
}
.btn-theme-sd {
    background-color: #6c5ce7;
    border-color: #6c5ce7;
    color: #fff;
}
.btn-theme-sd:hover,
.btn-theme-sd:focus,
.btn-theme-sd:active {
    background-color: #5a4bd1;
    border-color: #5a4bd1;
    color: #fff;
}
/* ปุ่มผลการทดสอบตัวอย่างสี — โทนชมพู (10/08/2569) */
.btn-theme-result {
    background-color: #d6336c;
    border-color: #d6336c;
    color: #fff;
}
.btn-theme-result:hover,
.btn-theme-result:focus,
.btn-theme-result:active {
    background-color: #b82a5b;
    border-color: #b82a5b;
    color: #fff;
}

/* ─── ตาราง: badge/ปุ่ม ใช้ theme เดียวกับฟอร์ม (CM=teal #54BAB9, SD=ม่วง #6c5ce7) ─── */
/* badge ชนิดเอกสาร — โทนอ่อน (soft) เหมือน bg-label-* แต่เป็นสี theme */
.badge-doc-cm {
    background-color: #fff;
    color: #14706e;
    border: 2px solid #54BAB9;
    font-weight: 700;
}
.badge-doc-sd {
    background-color: #fff;
    color: #3a2db0;
    border: 2px solid #6c5ce7;
    font-weight: 700;
}
/* สถานะ "กำลังเทียบสี" (ขั้นตอนของ CM) ให้เป็นโทน teal */
.badge-status-cm {
    background-color: #e8f6f6;
    color: #1f7a78;
}

/* หัวตารางสีเข้ม (Dark Table head) — ตัวหนังสือขาว ตัวพิมพ์ใหญ่ */
#table-data thead.cm-thead-dark th {
    background-color: #6e6e78;
    color: #fff;
    border-color: #6e6e78;
    font-weight: 600;
    letter-spacing: .4px;
    text-transform: uppercase;
    vertical-align: middle;
}
#table-data thead.cm-thead-dark th small {
    color: rgba(255, 255, 255, .65) !important;
    text-transform: none;
    letter-spacing: 0;
}

/* หัวตารางคลิกเรียงลำดับได้ — hover เน้นพื้นหลัง, ไอคอนบอกทิศ */
#table-data th.th-sort {
    cursor: pointer;
    user-select: none;
}
#table-data th.th-sort:hover {
    background-color: #5c5c66;
}
.th-sort-icon {
    font-size: .9rem;
    opacity: .35;
    vertical-align: middle;
}

/* คอลัมน์ที่กำลังเรียง — เน้นทั้งคอลัมน์ (หัวตาราง + cell) ให้เห็นชัดทันที */
/* หัวตาราง: สี theme teal เข้ม ตัวอักษรขาว */
#table-data thead.cm-thead-dark th.col-sorted {
    background-color: #54BAB9;
    color: #fff;
    box-shadow: inset 0 -3px 0 #ffd43b;   /* ขีดเส้นใต้สีเหลืองเน้นซ้ำ */
}
#table-data thead.cm-thead-dark th.col-sorted:hover {
    background-color: #4aa9a8;
}
#table-data thead.cm-thead-dark th.col-sorted small {
    color: rgba(255, 255, 255, .8) !important;
}
/* cell ในคอลัมน์: ไม่ใส่พื้นหลัง ใส่แค่เส้นข้างซ้าย-ขวาให้เห็นเป็นแนวคอลัมน์ */
#table-data tbody td.col-sorted {
    box-shadow: inset 2px 0 0 #54BAB9, inset -2px 0 0 #54BAB9;
}
.th-sort-icon.active {
    opacity: 1;
    color: #ffd43b;        /* ลูกศรทิศทางสีเหลือง เด่นบนพื้น teal */
    font-size: 1.05rem;
    font-weight: 700;
    margin-left: .15rem;
}

/* พื้นหลังแถวตามชนิดเอกสาร (CM=teal, SD=ม่วง) + เส้นบอกชนิดด้านซ้าย */
/* ตั้งค่าผ่านตัวแปร --bs-table-bg ต่อแถว → hover ของ Bootstrap ยังทำงานทับได้ปกติ */
#table-data tbody tr.tr-cm { --bs-table-bg: #d6eeed; }
#table-data tbody tr.tr-sd { --bs-table-bg: #e6e1fb; }
/* ช่องสถานะ + จัดการ — พื้นหลังขาว (ไม่อิงสีพื้นแถว) */
#table-data tbody td.td-status,
#table-data tbody td.td-action,
#table-data tbody td.td-sdcount { background-color: #fff; }

/* filter ประเภทเอกสาร — option ที่ไม่ติ๊กให้จางลง เห็นชัดว่าอันไหนกำลังแสดง */
.doc-filter {
    font-size: 1rem;
}
.doc-filter .form-check:has(input:not(:checked)) .form-check-label {
    opacity: .4;
}
.doc-filter .form-check-label {
    cursor: pointer;
    transition: opacity .15s;
}

/* ── SweetAlert แจ้ง error ตอนบันทึก (09/11/2569 ตามที่ผู้ใช้สั่ง) — ใช้ผ่าน cmErrorAlert() ──
   กล่องมุมโค้ง · หัวข้อตัวหนาสีเข้ม · เส้นคั่นเหนือปุ่ม · ปุ่ม OK สีม่วง · ปุ่มปิด X มุมขวาบน */
.swal2-popup.wp-swal-err {
    width: 34em;
    padding: 1.75rem 1.5rem 1.5rem;
    border-radius: 1.25rem;
    box-shadow: 0 1.25rem 3rem rgba(15, 23, 42, .18);
}
.wp-swal-err .swal2-icon.swal2-warning {
    border-color: #ffc896;   /* สี warning ของ theme (#FF9F43) */
    background: #fff3e8;
    color: #ff9f43;
    margin-top: .5rem;
}
.wp-swal-err .swal2-title {
    color: #1e2235;
    font-size: 1.75rem;
    font-weight: 700;
    padding-top: .75rem;
}
.wp-swal-err .swal2-html-container {
    color: #5d6075;
    font-size: 1.15rem;
    margin-top: .5rem;
}
.wp-swal-err .swal2-actions {
    width: 100%;
    margin-top: 1.5rem;
    padding-top: 1.25rem;
    border-top: 1px solid #e6e8f0;
}
.wp-swal-err .swal2-confirm.wp-swal-err-btn {
    min-width: 8.5rem;
    padding: .65rem 2rem;
    border: 0;
    border-radius: .6rem;
    background: #6650dc;
    color: #fff;
    font-size: 1.15rem;
    font-weight: 600;
    box-shadow: 0 .4rem 1rem rgba(102, 80, 220, .3);
}
.wp-swal-err .swal2-confirm.wp-swal-err-btn:hover { background: #5641c9; }
.wp-swal-err .swal2-close { color: #6b6f85; font-size: 2.25rem; }
</style>

<body>
    <!-- Layout wrapper -->
    <div class="layout-wrapper layout-content-navbar">
        <div class="layout-container">
            <!-- Menu -->
            @include('layout/inc_sidemenu')
            <!-- / Menu -->

            <!-- Layout container -->
            <div class="layout-page">
                <!-- Navbar -->

                @include('layout/inc_topmenu')

                <!-- / Navbar -->

                <!-- Content wrapper -->
                <div class="content-wrapper">
                    <!-- Content -->

{{-- ฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝ --}}
<div class="container-xxl flex-grow-1 container-p-y">

    <!-- Header -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div>
                        <h3 class="mb-1">
                            <i class="ti ti-palette text-primary"></i>
                            เทียบสี
                        </h3>

                        <p class="text-muted mb-0">
                            จัดการงานเทียบสีและใบนำส่งตัวอย่าง
                        </p>
                    </div>

                    <div class="d-flex gap-2 flex-wrap">
                        <button class="btn btn-theme-cm"
                            data-bs-toggle="modal"
                            data-bs-target="#colorMatchingModal">
                            <i class="ti ti-file-text me-1"></i>
                            สร้างใบนำส่งเทียบสี
                        </button>

                        <button class="btn btn-theme-sd"
                            data-bs-toggle="modal"
                            data-bs-target="#sampleDeliveryModal">
                            <i class="ti ti-package me-1"></i>
                            สร้างใบส่ง ต.ย. ให้ลูกค้า
                        </button>

                        {{-- ปุ่มรายงานปุ่มเดียว (29/10/2569 ตามที่ผู้ใช้สั่ง): กด → เลือกรายงาน → กรอกเงื่อนไข → ออกรายงาน (#reportModal) --}}
                        <button class="btn btn-label-secondary border" onclick="reportOpen()">
                            <i class="ti ti-printer me-1"></i>
                            รายงาน
                        </button>
                    </div>

                </div>
            </div>
        </div>
    </div>

    {{-- ⏸ Summary ปิดไว้ก่อน (ค่อยเปิดใช้ภายหลัง) — โหลดผ่าน AJAX จาก color-matching/summary
    <div id="summary-data" class="row g-4 mb-4">
        @for ($i = 0; $i < 4; $i++)
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="placeholder-glow">
                            <span class="placeholder col-7 mb-2"></span>
                            <h4 class="mb-1"><span class="placeholder col-4"></span></h4>
                            <span class="placeholder col-8"></span>
                        </div>
                    </div>
                </div>
            </div>
        @endfor
    </div>
    --}}

    <!-- Table -->
    <div class="card">

        <div class="card-header border-bottom">

            {{-- แถบหัว: ปุ่มพับ/กางตัวกรอง + ปุ่มล้างตัวกรอง (ชิดขวาทั้งคู่) — ค่าเริ่มต้นคือ "ซ่อนไว้" --}}
            <div class="d-flex justify-content-end align-items-center gap-2">
                {{-- รายละเอียดการค้นหา — สรุปเงื่อนไขที่กรองอยู่ โชว์เฉพาะตอนพับตัวกรอง --}}
                <div id="filterSummary" class="d-flex flex-wrap align-items-center gap-1 me-auto"></div>
                <button type="button" id="btnToggleFilters" class="btn btn-label-primary btn-sm"
                    data-bs-toggle="collapse" data-bs-target="#cmFilterBox"
                    aria-expanded="false" aria-controls="cmFilterBox">
                    <i class="ti ti-filter me-1"></i>ตัวกรอง
                    <i class="ti ti-chevron-down ms-1 toggle-caret"></i>
                </button>
                <button type="button" id="btnResetFilters" class="btn btn-label-secondary btn-sm" onclick="resetFilters()">
                    <i class="ti ti-x me-1"></i>ล้างตัวกรอง<span class="filter-count ms-1"></span>
                </button>
            </div>

            <div class="collapse" id="cmFilterBox">
            <div class="pt-3">

            {{-- แถวตัวกรอง 1: ค้นหา + ช่วงวันที่ --}}
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label small fw-medium mb-1">ค้นหา <span class="text-muted fw-normal">(เลขที่ใบนำส่ง / เลขที่ใบส่ง ต.ย. / รหัสลูกค้า / ชื่อลูกค้า / สี)</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="ti ti-search"></i></span>
                        <input type="text" name="search"
                            class="form-control p_search"
                            oninput="loadData(page)">
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-medium mb-1">วันที่ส่งเทียบสี</label>
                    <div class="d-flex align-items-center gap-2">
                        <span class="small fw-medium">ตั้งแต่</span>
                        <input type="text" name="test_date_from" class="form-control flatpickr-date p_search"
                            placeholder="วว/ดด/ปปปป">
                        <span class="small fw-medium">ถึง</span>
                        <input type="text" name="test_date_to" class="form-control flatpickr-date p_search"
                            placeholder="วว/ดด/ปปปป">
                    </div>
                </div>
            </div>

            {{-- แถวตัวกรอง 2: ประเภทงาน + ปรับแก้ไข + Standard + สี + Lot --}}
            <div class="row g-3 align-items-end mt-1">
                <div class="col-md-3">
                    <label class="form-label small fw-medium mb-1">ประเภทงาน</label>
                    <select name="job_type" class="form-select p_search" onchange="loadData(page)">
                        <option value="">ทุกประเภท</option>
                        @foreach ($options['Type_Work'] as $opt)
                            <option value="{{ $opt }}">{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-medium mb-1">ปรับแก้ไข</label>
                    <select name="revision" class="form-select p_search" onchange="loadData(page)">
                        <option value="">ทั้งหมด</option>
                        @foreach ($options['Adj'] as $opt)
                            <option value="{{ $opt }}">{{ $opt }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-medium mb-1">Standard <span class="text-muted fw-normal">(เช่น PT 494 C)</span></label>
                    <input type="text" name="std" class="form-control p_search"
                        oninput="loadData(page)">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-medium mb-1">สี</label>
                    <input type="text" name="color" class="form-control p_search"
                        oninput="loadData(page)">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-medium mb-1">Resin (Match) <span class="text-muted fw-normal">(เช่น PVC, ABS)</span></label>
                    <input type="text" name="resin" class="form-control p_search"
                        oninput="loadData(page)">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-medium mb-1">Lot No. <span class="text-muted fw-normal">(เช่น 690112-1-2/01)</span></label>
                    <input type="text" name="lot" class="form-control p_search"
                        oninput="loadData(page)">
                </div>
            </div>
            <div class="d-flex justify-content-center align-items-center my-3">
                {{-- ประเภทเอกสาร (อยู่ตรงกลาง) — กลุ่ม checkbox เลือกได้หลายอัน (ติ๊ก=แสดง)
                     ค่าเริ่มต้น (data-default): ติ๊กใบนำส่งเทียบสี + ใบส่ง ต.ย. ที่ไม่มีใบเทียบสี · ไม่ติ๊กใบส่ง ต.ย. (29/10/2569 ตามที่ผู้ใช้สั่ง) --}}
                <div class="doc-filter d-flex align-items-center flex-wrap justify-content-center gap-3 py-2">
                    <div class="form-check mb-0">
                        <input class="form-check-input p_search" type="checkbox"
                            name="show_cm" value="1" id="filter_show_cm" data-default="1" checked onchange="loadData(page)">
                        <label class="form-check-label fw-medium d-flex align-items-center" for="filter_show_cm">
                            <i class="ti ti-file-text text-primary me-1"></i>ใบนำส่งเทียบสี
                        </label>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input p_search" type="checkbox"
                            name="show_sd" value="1" id="filter_show_sd" data-default="0" onchange="loadData(page)">
                        <label class="form-check-label fw-medium d-flex align-items-center" for="filter_show_sd">
                            <i class="ti ti-package text-info me-1"></i>ใบส่ง ต.ย.
                        </label>
                    </div>
                    {{-- ใบส่ง ต.ย. ที่ไม่มีใบเทียบสี (29/10/2569 ตามที่ผู้ใช้สั่ง) — "ใบส่ง ต.ย." ข้างบน = เฉพาะใบที่มีใบเทียบสี (ไม่ซ้อนกัน) --}}
                    <div class="form-check mb-0">
                        <input class="form-check-input p_search" type="checkbox"
                            name="show_sd_orphan" value="1" id="filter_show_sd_orphan" data-default="1" checked onchange="loadData(page)">
                        <label class="form-check-label fw-medium d-flex align-items-center" for="filter_show_sd_orphan">
                            <i class="ti ti-package-off text-warning me-1"></i>ใบส่ง ต.ย. ที่ไม่มีใบเทียบสี
                        </label>
                    </div>
                </div>
            </div>

            </div>
            </div>
            {{-- /#cmFilterBox --}}

            {{-- เรียงข้อมูล (คลิกหัวตาราง) + จำนวนต่อหน้า (ขวา) --}}
            {{-- state การเรียง — เก็บไว้นอก #table-data เพื่อให้คงค่าเมื่อตารางโหลดใหม่ (default = id desc = ล่าสุด) --}}
            <input type="hidden" name="sort_col" value="id" class="p_search">
            <input type="hidden" name="sort_dir" value="desc" class="p_search">
            <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                {{-- เรียงตามลำดับบันทึก (id) — ทำงานร่วมกับการคลิกหัวตาราง ผ่าน state เดียวกัน (sort_col/sort_dir) --}}
                <div class="d-flex align-items-center">
                    <label class="form-label small fw-medium mb-0 me-2 d-flex align-items-center"
                        title="เรียงตามลำดับการเพิ่มข้อมูลเข้าระบบ">
                        เรียงตามลำดับการเพิ่ม
                        <i class="ti ti-info-circle ms-1 text-muted"></i>
                    </label>
                    <select name="sort" class="form-select form-select-sm"
                        style="width: 210px;" onchange="onSortDropdown(this.value)">
                        <option value="desc">ล่าสุด</option>
                        <option value="asc">เก่าสุด</option>
                        <option value="" hidden>เรียงตามคอลัมน์ (คลิกหัวตาราง)</option>
                    </select>
                </div>
                <div class="d-flex align-items-center">
                    <label class="form-label small fw-medium mb-0 me-2">แสดง</label>
                    <select name="limit" class="form-select form-select-sm p_search"
                        style="width: 90px;" onchange='loadData("{{$page_url}}/datatable")'>
                        <option value="15">15</option>
                        <option value="50">50</option>
                        <option value="75">75</option>
                        <option value="100">100</option>
                        <option value="200">200</option>
                    </select>
                    <span class="ms-2 small fw-medium">รายการ/หน้า</span>
                </div>
            </div>
        </div>

        <div id="table-data">
            {{-- Table โหลดผ่าน AJAX จาก color-matching/datatable --}}
            <div class="text-center py-5 text-muted">
                <div class="spinner-border spinner-border-sm me-2"></div>
                กำลังโหลดข้อมูล...
            </div>
        </div>

    </div>

</div>
{{-- ฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝฝ --}}
                    <!-- / Content -->

                    <!-- Footer -->
                    @include('layout/inc_footer')
                    <!-- / Footer -->

                    <div class="content-backdrop fade"></div>
                </div>
                <!-- Content wrapper -->
            </div>
            <!-- / Layout page -->
        </div>

        <!-- Overlay -->
        <div class="layout-overlay layout-menu-toggle"></div>

        <!-- Drag Target Area To SlideIn Menu On Small Screens -->
        <div class="drag-target"></div>
    </div>
    <!--add  Modal -->
<!-- Quotation Modal -->


    @include('color-matching.modal-cm')
    @include('color-matching.modal-sd')
    @include('color-matching.modal-result')
    @include('color-matching.modal-detail')

    {{-- ═══ หน้าต่าง "รายงาน" (29/10/2569) — รวม 6 รายงาน PDF ไว้ที่เดียว: เลือกรายงาน → กรอกเงื่อนไข → ออกรายงาน ═══ --}}
    {{-- ผังตาม mockup ที่ผู้ใช้ส่งมา (29/10/2569): หัวมีไอคอนในกล่องสีอ่อน + เส้นคั่นหัว/ท้าย · ช่องวันที่มีไอคอนปฏิทินชิดขวา --}}
    <style>
        .sr-modal .modal-content { border-radius: 14px; }
        .sr-modal .modal-header { padding: 1.25rem 1.75rem; border-bottom: 1px solid #e9ecef; }
        .sr-modal .sr-icon { width: 44px; height: 44px; border-radius: 10px; background: #eceafd; color: #5a50e6;
                                      display: inline-flex; align-items: center; justify-content: center; font-size: 1.4rem; flex-shrink: 0; }
        .sr-modal .modal-title { font-size: 1.3rem; font-weight: 700; color: #2b2c40; }
        .sr-modal .modal-body { padding: 1.75rem 1.75rem 1.25rem; }
        .sr-modal .of-row .form-label { font-size: .95rem; }
        .sr-modal .form-control { height: 46px; }
        .sr-modal .sr-date { position: relative; }
        .sr-modal .sr-date .form-control { padding-right: 2.75rem; }
        .sr-modal .sr-date .flatpickr-wrapper { display: block; width: 100%; }
        .sr-modal .sr-date .ti { position: absolute; right: .9rem; top: 50%; transform: translateY(-50%);
                                          color: #a1a5b7; font-size: 1.2rem; pointer-events: none; }
        .sr-modal .modal-footer { padding: 1rem 1.75rem; border-top: 1px solid #e9ecef; }
        .sr-modal .modal-footer .btn { min-width: 110px; height: 42px; }
        .sr-modal .modal-footer .btn-primary, .sr-modal .modal-footer .btn-outline-primary { min-width: 160px; }
        .sr-modal .sr-step { font-weight: 600; color: #2b2c40; display: flex; align-items: center; gap: .5rem; }
        .sr-modal .sr-step-no { width: 24px; height: 24px; border-radius: 50%; background: #5a50e6; color: #fff;
                                display: inline-flex; align-items: center; justify-content: center; font-size: .8rem; }
        .sr-modal .sr-option { display: flex; align-items: center; gap: .6rem; width: 100%; height: 100%; margin: 0;
                               padding: .7rem .9rem; border: 1px solid #dbdade; border-radius: 10px; cursor: pointer; }
        .sr-modal .sr-option .ti { color: #a1a5b7; font-size: 1.2rem; }
        .sr-modal .sr-option:hover { border-color: #5a50e6; }
        .sr-modal .btn-check:checked + .sr-option { border-color: #5a50e6; background: #eceafd; color: #5a50e6; font-weight: 600; }
        .sr-modal .btn-check:checked + .sr-option .ti { color: #5a50e6; }
    </style>
    <div class="modal fade sr-modal" id="reportModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="d-flex align-items-center gap-3">
                        <span class="sr-icon"><i class="ti ti-printer"></i></span>
                        <h5 class="modal-title mb-0">รายงาน</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    {{-- ขั้นที่ 1: เลือกรายงาน — value ต้องตรงกับ key ใน RP_REPORTS (JS) --}}
                    <div class="sr-step mb-2"><span class="sr-step-no">1</span>เลือกรายงาน</div>
                    <div class="row g-2 mb-4">
                        @foreach ([
                            'sample'   => 'ใบส่งตัวอย่างเทียบสี (ตามรหัสลูกค้า)',
                            'withdraw' => 'รายงานการเบิกตัวอย่าง (ตามรหัสลูกค้า)',
                            'sale'     => 'รายงานการเบิกตัวอย่าง (ตามพนักงานขาย)',
                            'send'     => 'บันทึกใบนำส่งตัวอย่างเทียบสี',
                            'pending'  => 'รายงานเทียบสีค้างสะสม',
                            'match'    => 'รายงานเทียบสี',
                            'followup' => 'บันทึกติดตามผลการเทียบสี',
                        ] as $key => $label)
                            <div class="col-md-6">
                                <input type="radio" class="btn-check" name="rp_type" id="rp_type_{{ $key }}" value="{{ $key }}">
                                <label class="sr-option" for="rp_type_{{ $key }}">
                                    <i class="ti ti-file-text"></i><span>{{ $label }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    {{-- ขั้นที่ 2: เงื่อนไข — แต่ละช่องมี data-rp-field แสดง/ซ่อนตามรายงานที่เลือก --}}
                    <div class="sr-step mb-2 mt-5"><span class="sr-step-no">2</span>กรอกเงื่อนไข</div>
                    <div class="text-muted small" id="rp_hint">กรุณาเลือกรายงานก่อน</div>
                    <div class="of-form d-none" id="rp_fields" style="--of-lw: 130px;">
                        <div class="row gx-3 gy-3">
                            <div class="col-md-6 of-row" data-rp-field="custno">
                                <label class="form-label" for="sr_custno">รหัสลูกค้า <span class="text-danger">*</span></label>
                                <div class="of-ctl">
                                    <input type="text" id="sr_custno" class="form-control" maxlength="6" autocomplete="off">
                                    <div class="form-text" id="sr_custname"></div>
                                </div>
                            </div>
                            <div class="col-md-6 of-row" data-rp-field="sale">
                                <label class="form-label" for="sl_sale">รหัสพนักงานขาย <span class="text-danger">*</span></label>
                                <div class="of-ctl">
                                    <input type="text" id="sl_sale" class="form-control" list="sl_sale_list" maxlength="10" autocomplete="off">
                                    <datalist id="sl_sale_list">
                                        @foreach ($sale_codes as $s)
                                            <option value="{{ $s }}"></option>
                                        @endforeach
                                    </datalist>
                                </div>
                            </div>
                            <div class="w-100 mt-0"></div>{{-- ตัดแถว: วันที่อยู่แถวถัดไป --}}
                            <div class="col-md-6 of-row" data-rp-field="from">
                                <label class="form-label" for="rp_from" id="rp_from_label">จากวันที่</label>
                                <div class="of-ctl sr-date">
                                    <input type="text" id="rp_from" class="form-control" autocomplete="off">
                                    <i class="ti ti-calendar"></i>
                                </div>
                            </div>
                            <div class="col-md-6 of-row of-row-auto" data-rp-field="to">
                                <label class="form-label" for="rp_to">ถึงวันที่</label>
                                <div class="of-ctl sr-date">
                                    <input type="text" id="rp_to" class="form-control" autocomplete="off">
                                    <i class="ti ti-calendar"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">ปิด</button>
                    <button type="button" class="btn btn-primary" id="rp_print" onclick="reportPrint()" disabled>
                        <i class="ti ti-printer me-2"></i>ออกรายงาน
                    </button>
                </div>
            </div>
        </div>
    </div>


    <!--edit  Modal -->
    <div class="modal fade modalHeadDecor" id="editModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <form id="insert_category" enctype="multipart/form-data">
                @csrf
                <div class="modal-content rounded-0">
                    <div class="modal-header rounded-0">
                        <h5 class="modal-title" id="exampleModalLabel1">เพิ่มข้อมูลหมวดหมู่</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    @include('category/form')
                </div>
            </form>
        </div>
    </div>
    <!-- / Layout wrapper -->
    @include('layout/inc_js')
<script>
    var page = "{{$page_url}}/datatable";
        var searchData = {};
        // กัน AJAX race (ต้องประกาศก่อนเรียก loadData ครั้งแรก — เลี่ยง hoisting ทำให้ dtSeq เป็น NaN)
        var dtXhr = null;
        var dtSeq = 0;

        // ป้ายชื่อของแต่ละช่องกรอง — ใช้ประกอบแถบ "รายละเอียดการค้นหา" (#filterSummary)
        // ⚠ ต้องประกาศตรงนี้ (ก่อน loadData ครั้งแรก) เพราะ renderFilterSummary() ถูกเรียกใน loadData
        //   ถ้าไปประกาศท้ายไฟล์ ตัวแปรจะยังเป็น undefined ตอนโหลดหน้า → throw แล้ว spinner ค้าง
        var FILTER_LABELS = {
            search:         'ค้นหา',
            test_date_from: 'วันที่ส่งเทียบสี ตั้งแต่',
            test_date_to:   'ถึง',
            job_type:       'ประเภทงาน',
            revision:       'ปรับแก้ไข',
            std:            'Standard',
            color:          'สี',
            resin:          'Resin',
            lot:            'Lot No.'
        };

        loadData(page);

        // ────────────────────────────────────────────────────────
        //  ยกระดับ select + Flatpickr init
        //  ⚠ ลำดับสำคัญ: ยกระดับ select ก่อน flatpickr — เพื่อให้ flatpickr สร้าง <select> เดือน
        //  ทีหลัง (กันปัญหา UI flatpickr พังเหมือนรอบก่อน)
        // ────────────────────────────────────────────────────────
        $(function() {
            // ── select ทั้งหน้า (ตัวกรอง + modal) ──
            // ตัวช่วยกลางใน layout/inc_js เลือกให้เองตามจำนวนตัวเลือก:
            //   ตั้งแต่ 10 ตัวขึ้นไป → select2 (พิมพ์ค้นหาได้)  ต่ำกว่านั้น → bootstrap-select
            // ช่องในฟอร์ม CM/SD ที่ติด class select2-tags = พิมพ์ค่านอกรายการเองได้
            //   (= ช่อง "อื่นๆ ระบุ" ในฟอร์มกระดาษ + กันค่าเดิมใน DB หาย) จึงบังคับเป็น select2 เสมอ
            //   ยกเว้นประเภท (TestType) ที่เป็นค่าตายตัว 1-4 → ห้ามพิมพ์ค่าใหม่
            enhanceSelects();

            // ── Flatpickr ── หลัง select2 ──
            flatpickr('.flatpickr-date', {
                dateFormat: 'd/m/Y',
                allowInput: true,
                static: true,
                disableMobile: true,
                onChange: function(_, _str, instance) {
                    if (instance.input.classList.contains('p_search')) {
                        loadData(page);
                    }
                }
            });

            // ปิด autocomplete ของช่องวันที่ทั้งหมด (flatpickr + native date)
            // กัน dropdown ประวัติของเบราว์เซอร์มาบังปฏิทิน
            $('.flatpickr-date, input[type="date"]').attr('autocomplete', 'off');

            // sync dropdown "เรียงตาม" ให้ตรงกับ state การเรียงเริ่มต้น (id desc = ล่าสุด)
            syncSortDropdown();
        });

        // เก็บ filter ที่กรอกใน UI เป็น object — ใช้ทั้ง loadData() และ loadSummary()
        function collectSearchData(){
            var data = {};
            $('.p_search').each(function() {
                var inputName = $(this).attr('name');
                var inputValue = $(this).val();
                // checkbox/radio: ส่งเฉพาะตัวที่เลือก + มีค่า (ข้าม "ทั้งหมด" value="")
                if ($(this).is(':checkbox, :radio')) {
                    if ($(this).is(':checked') && inputValue !== '' && inputValue !== null) {
                        data[inputName] = inputValue;
                    }
                    return;
                }
                if (inputValue !== '' && inputValue !== null) {
                    data[inputName] = inputValue;
                }
            });
            return data;
        }

        // ประเภทเอกสาร (checkbox) ต่างจากค่าเริ่มต้น data-default หรือไม่
        function docFilterChanged(){
            var changed = false;
            $('.p_search[type="checkbox"]').each(function(){
                if ($(this).is(':checked') !== (String($(this).data('default')) === '1')) changed = true;
            });
            return changed;
        }

        // อัปเดตสีปุ่ม "ล้างตัวกรอง" ตามว่ามี filter ใช้งานอยู่กี่ตัว (ไม่นับ limit)
        function updateFilterButtonState(){
            var count = 0;
            $('.p_search:not([name="limit"]):not([name="sort_col"]):not([name="sort_dir"])').each(function(){
                if ($(this).is(':checkbox, :radio')) return;   // นับแยกด้านล่าง
                var v = $(this).val();
                if (v !== '' && v !== null) count++;
            });
            // ประเภทเอกสาร: นับเป็น filter เมื่อสถานะต่างจากค่าเริ่มต้น (data-default — 29/10/2569)
            if (docFilterChanged()) count++;
            var $btn = $('#btnResetFilters');
            if (count > 0) {
                $btn.removeClass('btn-label-secondary').addClass('btn-danger');
                $btn.find('.filter-count').text('(' + count + ')');
            } else {
                $btn.removeClass('btn-danger').addClass('btn-label-secondary');
                $btn.find('.filter-count').text('');
            }

            renderFilterSummary();
        }

        // ── รายละเอียดการค้นหา (โชว์ตอนพับตัวกรอง) — ป้ายชื่อ FILTER_LABELS ประกาศไว้ต้นสคริปต์ ──
        // escape ค่าที่ผู้ใช้พิมพ์ก่อนยัดลง HTML (กัน XSS จากคำค้น)
        function escHtml(s){ return $('<div>').text(s == null ? '' : s).html(); }

        function renderFilterSummary(){
            var chips = [];
            $('.p_search:not([name="limit"]):not([name="sort_col"]):not([name="sort_dir"])').each(function(){
                if ($(this).is(':checkbox')) return;   // ประเภทเอกสาร: สรุปแยกด้านล่าง
                var label = FILTER_LABELS[$(this).attr('name')];
                if (!label) return;
                // ตัดสินว่า "ไม่ได้กรอง" จาก value เสมอ — ตัวเลือก "ทั้งหมด/ทุกประเภท" มี value ว่างแต่มีข้อความ
                var raw = $(this).val();
                if (raw === '' || raw === null) return;
                // select: แสดงข้อความของตัวเลือก ไม่ใช่ value
                var val = $(this).is('select') ? $(this).find('option:selected').text().trim() : raw;
                chips.push('<span class="badge bg-label-primary fw-normal">'
                    + '<span class="text-dark fw-medium">' + escHtml(label) + ':</span> '
                    + escHtml(val) + '</span>');
            });
            // ประเภทเอกสาร: บอกเฉพาะเมื่อต่างจากค่าเริ่มต้น (ติ๊กใบนำส่งเทียบสี · ไม่ติ๊กใบส่ง ต.ย.)
            var $cb = $('.p_search[type="checkbox"]');
            if (docFilterChanged()) {
                var docs = $cb.filter(':checked').map(function(){
                    return $('label[for="' + this.id + '"]').text().trim();
                }).get();
                chips.push('<span class="badge bg-label-primary fw-normal">'
                    + '<span class="text-dark fw-medium">ประเภทเอกสาร:</span> '
                    + escHtml(docs.length ? docs.join(', ') : 'ไม่เลือกเลย') + '</span>');
            }
            $('#filterSummary').html(chips.join(''));   // ไม่มีตัวกรอง = ปล่อยว่าง
        }

        // หมุนลูกศรตามสถานะพับ/กาง + ซ่อนแถบสรุปตอนกาง (ข้างในเห็นค่าจริงอยู่แล้ว)
        $(document).on('show.bs.collapse hide.bs.collapse', '#cmFilterBox', function(e){
            $('#btnToggleFilters .toggle-caret')
                .toggleClass('ti-chevron-down', e.type === 'hide')
                .toggleClass('ti-chevron-up',   e.type === 'show');
            $('#filterSummary').toggleClass('d-none', e.type === 'show');
        });

        // กัน AJAX race: ยกเลิก request เก่า + รับเฉพาะผลของ request ล่าสุด
        // (ช่องค้นหาเป็น oninput ยิงถี่ → ผลอาจกลับมาไม่เรียงลำดับ ทับกันเอง)
        // หมายเหตุ: dtXhr/dtSeq ประกาศไว้ด้านบนแล้ว (ก่อน loadData แรก)
        function loadData(pages){
            updateFilterButtonState();
            searchData = collectSearchData();
            page = pages;

            var seq = ++dtSeq;
            if (dtXhr) dtXhr.abort();        // ตัด request ก่อนหน้าที่ยังค้าง
            showTableLoading();              // server ช้า — บอกผู้ใช้ว่ากำลังดึงข้อมูล (16/09/2569)

            dtXhr = $.ajax({
                type: "GET",
                url: pages,
                data: searchData,
                success: function(data) {
                    if (seq !== dtSeq) return;   // มี request ใหม่กว่าแล้ว → ทิ้งผลเก่า
                    $("#table-data").html(data);
                    // loadSummary(); // ⏸ ปิด summary ไว้ก่อน — ค่อยเปิดเมื่อต้องใช้
                },
                error: function(xhr, status) {
                    if (seq !== dtSeq || status === 'abort') return;   // request เก่าถูกตัดทิ้ง = ปกติ
                    showTableError();
                },
                complete: function() {
                    if (seq === dtSeq) dtXhr = null;
                }
            });
        }

        // ────────────────────────────────────────────────────────
        //  เรียงลำดับ — state เดียว (sort_col/sort_dir) ใช้ร่วมกัน 2 ทาง:
        //   1) dropdown "เรียงตาม" (ล่าสุด/เก่าสุด = เรียงตาม id)
        //   2) คลิกหัวตาราง (เรียงตามคอลัมน์ใดก็ได้)
        // ────────────────────────────────────────────────────────
        function setSort(col, dir) {
            $('input[name="sort_col"]').val(col);
            $('input[name="sort_dir"]').val(dir);
            syncSortDropdown();
            loadData(page);
        }

        // dropdown สะท้อนเฉพาะการเรียงตามลำดับบันทึก (id) → เลือก ล่าสุด/เก่าสุด
        // ถ้าเรียงตามคอลัมน์อื่น → แสดง option "เรียงตามคอลัมน์…"
        function syncSortDropdown() {
            var col = $('input[name="sort_col"]').val();
            var dir = $('input[name="sort_dir"]').val();
            $('select[name="sort"]').val(col === 'id' ? dir : '');
        }

        // เลือกจาก dropdown → เรียงตาม id ทิศตามที่เลือก
        function onSortDropdown(val) {
            if (val === '') return;   // option ตัวบอกสถานะ (เรียงตามคอลัมน์) — ไม่ทำอะไร
            setSort('id', val);
        }

        // คลิกหัวตาราง: คอลัมน์เดิมซ้ำ = สลับ asc/desc; คอลัมน์ใหม่ = เริ่มที่ asc
        // (handler แบบ delegated เพราะ thead อยู่ใน #table-data ที่โหลดใหม่ทุกครั้งผ่าน AJAX)
        $(document).on('click', '#table-data th[data-sort]', function () {
            var col    = String($(this).data('sort'));
            var curCol = $('input[name="sort_col"]').val();
            var curDir = $('input[name="sort_dir"]').val();
            var dir    = (curCol === col) ? (curDir === 'asc' ? 'desc' : 'asc') : 'asc';
            setSort(col, dir);
        });

        function loadSummary(){
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/summary",
                data: collectSearchData(),
                success: function(data) {
                    $("#summary-data").html(data);
                }
            });
        }

        function resetFilters() {
            // ไม่ล้าง name="limit" (รายการ/หน้า) และ sort_col/sort_dir (การเรียง) — เป็นการตั้งค่าแสดงผล ไม่ใช่ตัวกรอง
            $('.p_search:not([name="limit"]):not([name="sort_col"]):not([name="sort_dir"])').each(function () {
                const $input = $(this);
                // flatpickr: เคลียร์ผ่าน instance เพื่อให้ช่องวันที่ว่างจริง
                if ($input.hasClass('flatpickr-date')) {
                    const fp = this._flatpickr;
                    if (fp) fp.clear();
                    else    $input.val('');
                    return;
                }
                // select2: ต้อง trigger change.select2 เพื่อ refresh UI ไม่ให้ค้างค่าเดิม
                if ($input.is('select')) {
                    $input.val('').trigger('change.select2');
                    return;
                }
                // ประเภทเอกสาร: ล้างตัวกรอง = กลับเป็นค่าเริ่มต้น (data-default — 29/10/2569)
                if ($input.is(':checkbox')) {
                    $input.prop('checked', String($input.data('default')) === '1');
                    return;
                }
                $input.val('');
            });
            loadData("{{$page_url}}/datatable");
        }
        // ────────────────────────────────────────────────────────
        //  CRUD: testmain (Color Matching + Sample Delivery)
        // ────────────────────────────────────────────────────────

        const CSRF = "{{ csrf_token() }}";

        // flag กันไม่ให้ show.bs.modal reset ข้อมูลที่ view() เพิ่งเติม (โหมดแก้ไข)
        let cmEditing = false;
        let sdEditing = false;

        // เปิด modal ใบนำส่งเทียบสีในโหมด create — เคลียร์ form
        $('#colorMatchingModal').on('show.bs.modal', function () {
            if (cmEditing) return;   // โหมดแก้ไข → view() เติมข้อมูลแล้ว ห้าม reset
            resetColorMatchingForm();
        });
        // ปิด modal → กลับเป็นโหมด create เสมอ
        $('#colorMatchingModal').on('hidden.bs.modal', function () { cmEditing = false; });

        function resetColorMatchingForm() {
            $('#form_color_matching')[0].reset();
            // select2 ต้อง trigger change เพื่อ refresh UI ไม่ให้ค้างค่าเดิม
            // multiple ต้องล้างด้วย [] (ไม่ใช่ '') และทิ้ง option ที่เป็น tag พิมพ์เอง กันสะสมข้ามใบ
            $('#form_color_matching select').each(function () {
                const $sel = $(this);
                $sel.find('option[data-select2-tag]').remove();
                $sel.val($sel.prop('multiple') ? [] : '').trigger('change.select2');
            });
            $('#form_color_matching [name="custname"], #form_color_matching [name="custnameEN"]').prop('readonly', false);
            $('#form_color_matching [name="_mode"]').val('create');
            $('#form_color_matching [name="_pk"]').val('');
            syncCustResinKg();
            syncCmCancelReq();
            cmSendNoMark('');
            // โหมดสร้างใหม่ → ยังไม่มี record ให้ลบ
            $('#btn_delete_cm').addClass('d-none').removeData('id').removeData('label');
        }

        // ── เม็ดพลาสติกที่ใช้เทียบสี (02/11/2569) ──
        // ช่องจำนวน กก. กรอกได้เฉพาะตอนติ๊ก "ใช้เม็ดของลูกค้า"
        function syncCustResinKg() {
            const isCust = $('#cm_resin_cust').is(':checked');
            const $kg = $('#form_color_matching [name="CustResinKg"]').prop('disabled', !isCust);
            if (!isCust) $kg.val('');
        }

        // ติ๊กได้ข้อเดียว — ติ๊กข้อใหม่แล้วปลดข้อเดิม
        $('#form_color_matching').on('change', '.cm-resin-source', function () {
            if (this.checked) $('.cm-resin-source').not(this).prop('checked', false);
            syncCustResinKg();
        });

        // ── Auto-fill ชื่อลูกค้าจากรหัส (custno) ในฟอร์มเทียบสี ──
        // พิมพ์รหัส → ดึง name(ไทย)/nameEN(อังกฤษ) จากตาราง customer มาเติม + ล็อกแก้ไขไม่ได้
        // ถ้าไม่พบรหัส → ปลดล็อกให้กรอกเองเหมือนเดิม
        // ใช้กับฟอร์มใบส่ง ต.ย. (SD) ด้วย (27/10/2569) — ตัวจับเวลาแยกต่อฟอร์ม
        $('#form_color_matching, #form_sample_delivery').on('input', '[name="custno"]', function () {
            const $f   = $(this).closest('form');
            const code = $(this).val().trim();
            const $th  = $f.find('[name="custname"]');
            const $en  = $f.find('[name="custnameEN"]');
            const form = $f[0];

            clearTimeout(form._custLookupTimer);

            // รหัสว่าง → ปลดล็อกให้กรอกเอง
            if (code === '') {
                $th.add($en).prop('readonly', false);
                return;
            }

            form._custLookupTimer = setTimeout(function () {
                $.ajax({
                    type: 'GET',
                    url: '{{$page_url}}/customer/' + encodeURIComponent(code),
                    success: function (resp) {
                        if (resp && resp.found) {
                            $th.val(resp.name   ?? '').prop('readonly', true);
                            $en.val(resp.nameEN ?? '').prop('readonly', true);
                            // ใบส่ง ต.ย.: Sale No. = รหัสผู้ขายของลูกค้า (customer.sale) — ยังแก้ไขได้ (02/11/2569)
                            if (form.id === 'form_sample_delivery') $f.find('[name="sale"]').val(resp.sale ?? '');
                        } else {
                            // ไม่พบรหัส → ล้างชื่อให้ว่าง แล้วปลดล็อกให้กรอกเอง
                            $th.add($en).val('').prop('readonly', false);
                        }
                    },
                    error: function () {
                        $th.add($en).prop('readonly', false);
                    }
                });
            }, 300);
        });

        // เปิด modal ใบส่ง ต.ย. ในโหมด create — เคลียร์ form
        $('#sampleDeliveryModal').on('show.bs.modal', function () {
            if (sdEditing) return;   // โหมดแก้ไข → ห้าม reset
            resetSampleDeliveryForm();
        });
        $('#sampleDeliveryModal').on('hidden.bs.modal', function () { sdEditing = false; });

        function resetSampleDeliveryForm() {
            $('#form_sample_delivery')[0].reset();
            $('#form_sample_delivery select').val('').trigger('change.select2');
            $('#form_sample_delivery [name="custname"], #form_sample_delivery [name="custnameEN"]').prop('readonly', false);
            $('#form_sample_delivery [name="_mode"]').val('create');
            $('#form_sample_delivery [name="_pk"]').val('');
            $('#form_sample_delivery [name="SendNo"]').val('');
            // โหมดสร้างใหม่ → ยังไม่มี record ให้ลบ
            $('#btn_delete_sd').addClass('d-none').removeData('id').removeData('label');
            $('#form_sample_delivery').data('sdSiblings', 0);
            sdItemsReset();
            sdItemsSetSingle(false);
        }

        // ── ตาราง "รายการตัวอย่าง" ในฟอร์ม SD (29/10/2569) — 1 แถว = ใบส่ง ต.ย. 1 ใบ ──
        // แถวแรกใช้ name เดิม (TestDesc/ResinMatch/PHR/lotno) · แถวที่เพิ่มอ้างช่องด้วย data-f
        const SD_ITEM_FIELDS = ['TestDesc', 'ResinMatch', 'PHR', 'Wage', 'lotno'];

        // ── ช่องในตารางขยายตามข้อความที่กรอก (02/11/2569 ตามที่ผู้ใช้สั่ง — แบบ oiAutoGrow ของฟอร์มใบสั่งซื้อ) ──
        // วัดข้อความด้วย canvas แล้วตั้ง min-width ที่ input → คอลัมน์กว้างตาม (ไม่หดต่ำกว่าความกว้างตั้งต้นของ th)
        // ตารางอยู่ใน .table-responsive จึงเลื่อนแนวนอนได้เมื่อรวมกันกว้างเกินฟอร์ม
        const SD_MAX_W = 480;
        let _sdCanvas = null;

        function sdAutoGrow(el) {
            const cs = getComputedStyle(el);
            if (!cs.fontSize || parseFloat(cs.fontSize) === 0) return;   // modal ยังซ่อนอยู่ วัดไม่ได้
            if (!_sdCanvas) _sdCanvas = document.createElement('canvas').getContext('2d');
            _sdCanvas.font = cs.fontWeight + ' ' + cs.fontSize + ' ' + cs.fontFamily;
            const pad = parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight)
                      + parseFloat(cs.borderLeftWidth) + parseFloat(cs.borderRightWidth);
            const text = String(el.value ?? '');
            // ช่องว่าง = ปล่อยตามความกว้างคอลัมน์เดิม · 14 = เผื่อ caret (+ ปุ่มเลื่อนของช่องตัวเลข)
            el.style.minWidth = text === ''
                ? ''
                : Math.min(Math.ceil(_sdCanvas.measureText(text).width + pad + (el.type === 'number' ? 30 : 14)), SD_MAX_W) + 'px';
        }

        function sdAutoGrowAll() {
            $('#sd_items_body input').each(function () { sdAutoGrow(this); });
        }

        // input = พิมพ์เอง · blur = js-comma จัดรูปแบบตัวเลขใหม่
        $('#sd_items_body').on('input change blur', 'input', function () { sdAutoGrow(this); });
        $('#sampleDeliveryModal').on('shown.bs.modal', sdAutoGrowAll);

        function sdItemsRenumber() {
            $('#sd_items_body tr.sd-item').each(function (i) { $(this).find('.sd-item-no').text(i + 1); });
        }

        // อ่านค่าทุกแถว (ตามลำดับบนจอ)
        function sdItemsValues() {
            return $('#sd_items_body tr.sd-item').map(function () {
                const $tr = $(this), v = {};
                SD_ITEM_FIELDS.forEach(function (f) { v[f] = String($tr.find('[data-f="' + f + '"]').val() ?? '').trim(); });
                return v;
            }).get();
        }

        // เหลือแถวแรกแถวเดียว (ค่าของแถวแรกไม่แตะ)
        function sdItemsReset() {
            $('#sd_items_body tr.sd-item').not('.sd-item-first').remove();
            $('#sd_items_body [data-f="lotno"]').removeClass('is-invalid');
            sdItemsRenumber();
            sdAutoGrowAll();
        }

        // ── SweetAlert แจ้ง error ตอนบันทึก CM / SD (09/11/2569) — หน้าตาตาม CSS .wp-swal-err ด้านบน ──
        function cmErrorAlert(text) {
            return Swal.fire({
                title: 'ไม่สามารถบันทึกได้',
                text: text,
                icon: 'warning',   // ไอคอนตกใจ (!) — 09/11/2569 ตามที่ผู้ใช้สั่ง
                confirmButtonText: 'OK',
                showCloseButton: true,
                buttonsStyling: false,
                heightAuto: false,
                customClass: { popup: 'wp-swal-err', confirmButton: 'wp-swal-err-btn' },
            });
        }

        // ── ตรวจเลขที่ใบนำส่งเทียบสีซ้ำตอนกรอก (09/11/2569) — server ตรวจซ้ำอีกชั้นตอนบันทึก (cmSendNoExists) ──
        function cmSendNoMark(msg) {
            $('#form_color_matching [name="SendNo"]').toggleClass('is-invalid', !!msg)
                .siblings('.cm-sendno-msg').text(msg || '');
        }

        function cmSendNoCheck() {
            const $in = $('#form_color_matching [name="SendNo"]');
            const v = String($in.val() ?? '').trim();
            cmSendNoMark('');
            if (v === '') return;
            $.ajax({
                type: 'GET',
                url: '{{$page_url}}/check-sendno',
                data: { sendno: v, exclude_id: $('#form_color_matching [name="_pk"]').val() || '' },
                success: function (resp) {
                    if (String($in.val() ?? '').trim() !== v) return;   // ผู้ใช้พิมพ์ต่อไปแล้ว
                    if (resp && resp.exists) cmSendNoMark('เลขที่ใบนำส่งเทียบสี "' + v + '" มีอยู่แล้ว');
                }
            });
        }

        // ตรวจระหว่างพิมพ์ (หน่วง 400ms หลังหยุดพิมพ์) + ตอนออกจากช่อง
        // ⚠ ห้ามพึ่ง 'change' อย่างเดียว — ยิงเฉพาะตอนค่าต่างจากรอบก่อน: แก้แล้วกลับมาเป็นเลขเดิม ข้อความหายไม่กลับมา
        let cmSendNoTimer = null;
        $('#form_color_matching').on('input', '[name="SendNo"]', function () {
            cmSendNoMark('');
            clearTimeout(cmSendNoTimer);
            cmSendNoTimer = setTimeout(cmSendNoCheck, 400);
        });
        $('#form_color_matching').on('blur', '[name="SendNo"]', function () {
            clearTimeout(cmSendNoTimer);
            cmSendNoCheck();
        });

        // ── ตรวจ Lot No. ซ้ำตอนกรอก (29/10/2569) — ซ้ำกับแถวอื่นในตาราง หรือซ้ำกับใบที่มีอยู่แล้ว ──
        // server ตรวจซ้ำอีกชั้นตอนบันทึก (ColorMatchingController::lotDuplicateError)
        function sdLotMark(el, msg) {
            $(el).toggleClass('is-invalid', !!msg).siblings('.sd-lot-msg').text(msg || '');
        }

        function sdLotCheck(el) {
            const v = String($(el).val() ?? '').trim();
            sdLotMark(el, '');
            // Lot No. ซ้ำได้แล้ว (09/11/2569 ตามที่ผู้ใช้สั่ง) — ปิดการตรวจ ลบ return นี้เพื่อเปิดคืน
            return;
            if (v === '') return;

            // ซ้ำกับแถวอื่นในตาราง (ไม่สนตัวพิมพ์เล็ก/ใหญ่)
            const dupInTable = $('#sd_items_body [data-f="lotno"]').not(el).filter(function () {
                return String($(this).val() ?? '').trim().toLowerCase() === v.toLowerCase();
            }).length > 0;
            if (dupInTable) { sdLotMark(el, 'Lot No. ซ้ำกับแถวอื่นในรายการ'); return; }

            // ซ้ำกับใบที่มีอยู่แล้ว — โหมดแก้ไขไม่นับใบตัวเอง
            $.ajax({
                type: 'GET',
                url: '{{$page_url}}/check-lot',
                data: { lotno: v, exclude_id: $('#form_sample_delivery [name="_pk"]').val() || '' },
                success: function (resp) {
                    if (String($(el).val() ?? '').trim() !== v) return;   // ผู้ใช้พิมพ์ต่อไปแล้ว
                    if (resp && resp.exists) sdLotMark(el, 'Lot No. นี้มีอยู่แล้ว: ' + (resp.used || []).join(', '));
                }
            });
        }

        function sdLotCheckAll() {
            $('#sd_items_body [data-f="lotno"]').each(function () { sdLotCheck(this); });
        }

        $('#sd_items_body').on('change', '[data-f="lotno"]', function () { sdLotCheck(this); });
        $('#sd_items_body').on('input', '[data-f="lotno"]', function () { sdLotMark(this, ''); });

        // single = โหมดแก้ไข (แก้ 1 ใบ) → ซ่อนปุ่มเพิ่ม/ลบแถว
        function sdItemsSetSingle(single) {
            $('#sd_items_add, #sd_items_table .sd-item-del-col, .sd-items-hint').toggleClass('d-none', !!single);
        }

        function sdItemsAdd() {
            const $tr = $($('#sd_item_tpl').html());
            $('#sd_items_body').append($tr);
            sdItemsRenumber();
            $tr.find('[data-f="TestDesc"]').trigger('focus');
        }

        // ลบแถว — เลื่อนค่าแถวถัดไปขึ้นมาแทน แล้วตัดแถวสุดท้ายทิ้ง (แถวแรกถือ name จึงต้องอยู่เสมอ)
        // เหลือแถวเดียว = ล้างค่าแทนการลบ
        function sdItemsRemove(index) {
            const vals = sdItemsValues();
            vals.splice(index, 1);
            const $rows = $('#sd_items_body tr.sd-item');
            $rows.each(function (i) {
                const v = vals[i] || {};
                SD_ITEM_FIELDS.forEach(function (f) { $(this).find('[data-f="' + f + '"]').val(v[f] ?? ''); }, this);
            });
            if ($rows.length > 1) $rows.last().remove();
            sdItemsRenumber();
            sdLotCheckAll();   // ค่าเลื่อนแถวแล้ว → ตรวจซ้ำใหม่ทั้งตาราง
            sdAutoGrowAll();
        }

        // แถวที่จะบันทึก — ตัดแถวที่ว่างทั้ง 4 ช่องทิ้ง
        function sdItemsCollect() {
            return sdItemsValues().filter(function (v) {
                return SD_ITEM_FIELDS.some(function (f) { return v[f] !== ''; });
            });
        }

        $('#sd_items_add').on('click', sdItemsAdd);
        $('#sd_items_body').on('click', '.sd-item-del', function () {
            sdItemsRemove($('#sd_items_body tr.sd-item').index($(this).closest('tr')));
        });

        // ── พิมพ์ "เลขที่ใบนำส่งเทียบสี (อ้างอิง)" ในฟอร์ม SD ──
        // → ดึง record CM ตาม SendNo มาเติมช่องที่ตรงกัน (ลูกค้า/สี)
        //   และนำ SendNo ไปตั้งต้นในช่อง "เลขที่ใบส่ง ต.ย." (ผู้ใช้พิมพ์เพิ่มได้)
        // เติมส่วน "ข้อมูลสี" ในฟอร์ม SD จาก record ใบนำส่งเทียบสี (เป็น field แก้ไขได้ เหมือน CM)
        // ใช้ fillForm เพื่อให้ select2 รีเฟรช + เพิ่ม option ที่ไม่มีในรายการให้อัตโนมัติ
        function fillSdColorInfo($f, resp) {
            resp = resp || {};
            fillForm('#form_sample_delivery', {
                STD:        resp.STD         ?? '', // Standard: ดึงจากใบนำส่งเทียบสีเป็นค่าตั้งต้น (แก้ไขได้ 16/10/2569)
                TestDesc:   resp.color       ?? '', // รายละเอียด: ดึงจาก "สี" (color) ของใบนำส่งเทียบสี
                ResinMatch: resp.CustPigment ?? '', // Resin (Match): ดึงจาก "เม็ดที่ลูกค้าใช้" (CustPigment) เช่น AS50%+ABS50%
                remark:     resp.Mems        ?? '', // หมายเหตุ: ดึงจาก "หมายเหตุ" (Mems) ของใบนำส่งเทียบสี (09/11/2569 · แก้ไขได้)
            });
            sdAutoGrowAll();   // ค่าที่เติมด้วย .val() ไม่ยิง event input
        }

        let sdRefTimer = null;
        $('#form_sample_delivery').on('input', '[name="SendNo"]', function () {
            const sendNo = $(this).val().trim();
            clearTimeout(sdRefTimer);
            if (sendNo === '') return;

            sdRefTimer = setTimeout(function () {
                $.ajax({
                    type: 'GET',
                    url: '{{$page_url}}/ref?sendno=' + encodeURIComponent(sendNo),
                    success: function (resp) {
                        const $f = $('#form_sample_delivery');
                        // ไม่พบ → ล้างช่องที่ auto-fill มาจากใบอ้างอิง (ลูกค้า/ข้อมูลสี)
                        if (!resp || !resp.found) {
                            $f.find('[name="custno"], [name="custname"], [name="custnameEN"], [name="sale"]').val('');
                            fillSdColorInfo($f, {});
                            return;
                        }
                        $f.find('[name="custno"]').val(resp.custno ?? '');
                        $f.find('[name="custname"]').val(resp.custname ?? '');
                        $f.find('[name="custnameEN"]').val(resp.custnameEN ?? '');
                        // Sale No. = รหัสผู้ขายของลูกค้าในฐานข้อมูลลูกค้า (02/11/2569) — ไม่มี = ค่าเดิมของใบนำส่ง
                        $f.find('[name="sale"]').val(resp.customer_sale || (resp.sale ?? ''));
                        // เติม "ข้อมูลสี" จากใบนำส่งเทียบสี (ผู้ใช้แก้ไขต่อได้)
                        fillSdColorInfo($f, resp);
                        // นำ SendNo ตั้งต้นในช่องเลขที่ใบส่ง ต.ย. เฉพาะเมื่อยังว่าง (กันทับค่าตอนแก้ไข)
                        if (!$f.find('[name="Testno"]').val()) {
                            $f.find('[name="Testno"]').val(sendNo);
                        }
                        // นำ SendNo แสดงในช่องเลขที่ใบรายงานผลด้วย เฉพาะเมื่อยังว่าง (กันทับค่าที่แก้ไข)
                        if (!$f.find('[name="rptno"]').val()) {
                            $f.find('[name="rptno"]').val(sendNo);
                        }
                    }
                });
            }, 300);
        });

        // ── แก้ไข ใบนำส่งเทียบสี (CM) — โหลด record (by id) มาเติม form แล้วเปิด modal ──
        function view(id) {
            cmEditing = true;
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/" + encodeURIComponent(id),
                success: function(row) {
                    fillForm('#form_color_matching', row);
                    $('#form_color_matching [name="_mode"]').val('edit');
                    $('#form_color_matching [name="_pk"]').val(row.id);
                    // โหมดแก้ไข → เปิดปุ่มลบใน footer ของ form (ป้ายกำกับ = เลขที่ใบนำส่งเทียบสี)
                    $('#btn_delete_cm')
                        .removeClass('d-none')
                        .data('id', row.id)
                        .data('label', row.SendNo ?? '');
                    $('#colorMatchingModal').modal('show');
                },
                error: function() {
                    cmEditing = false;
                    Swal.fire('ไม่พบข้อมูล', '', 'error');
                }
            });
        }

        // ── แก้ไข ใบส่ง ต.ย. (SD) — เปิด modal SD พร้อมข้อมูล (by id) ──
        function viewSampleDelivery(id) {
            sdEditing = true;
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/" + encodeURIComponent(id),
                success: function(row) {
                    fillForm('#form_sample_delivery', row);
                    // แก้ไข = 1 ใบ → ตารางรายการตัวอย่างเหลือแถวเดียว ไม่มีปุ่มเพิ่ม/ลบแถว
                    sdItemsReset();
                    sdItemsSetSingle(true);
                    // จำนวนใบส่ง ต.ย. อื่นของใบเทียบสีเดียวกัน — ใช้ถามตอนบันทึกว่าจะแก้ใบเดียวหรือทุกใบ
                    $('#form_sample_delivery').data('sdSiblings', parseInt(row.sd_siblings, 10) || 0);
                    $('#form_sample_delivery [name="_mode"]').val('edit');
                    $('#form_sample_delivery [name="_pk"]').val(row.id);
                    $('#form_sample_delivery [name="SendNo"]').val(row.SendNo ?? '');
                    // โหมดแก้ไข → เปิดปุ่มลบใน footer ของ form (ป้ายกำกับ = เลขที่ใบส่ง ต.ย.)
                    $('#btn_delete_sd')
                        .removeClass('d-none')
                        .data('id', row.id)
                        .data('label', row.Testno ?? '');
                    // ข้อมูลสี (color/ColorChar/TestType/pop/Model) ถูก fillForm เติมจากแถว SD แล้ว
                    // — ไม่ trigger ดึงจาก CM ซ้ำ เพื่อไม่ให้ทับค่าที่บันทึกไว้ของใบส่ง ต.ย.
                    $('#sampleDeliveryModal').modal('show');
                },
                error: function() {
                    sdEditing = false;
                    Swal.fire('ไม่พบข้อมูล', '', 'error');
                }
            });
        }

        // ────────────────────────────────────────────────────────
        //  คัดลอกเป็นใบใหม่ (27/10/2569 — แบบเดียวกับใบเสนอราคา)
        //  โหลดใบเดิมเติมฟอร์ม → สลับเป็นโหมดสร้างใหม่ (_pk ว่าง = insert) → ล้างเลขที่ใบ + ค่าที่เป็นของใบเดิม
        //  เลขที่ใบในระบบนี้ผู้ใช้พิมพ์เอง (ไม่มีตัวเดินเลข) ⇒ ช่องเลขที่ว่างไว้ให้กรอกใหม่ · server ไม่ได้แก้ (ใช้ /insert เดิม)
        // ────────────────────────────────────────────────────────

        function todayYmd() {
            const d = new Date();
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }

        // ป้าย "คัดลอกจาก …" บนหัว modal — ลบทิ้งเองเมื่อปิด modal
        function setCopyBadge(modalSel, label) {
            const $title = $(modalSel + ' .modal-title');
            $title.find('.copy-from').remove();
            $title.append($('<span class="badge bg-label-secondary ms-2 copy-from">')
                .text('คัดลอกจาก ' + (label || '-')));
        }
        $('#colorMatchingModal, #sampleDeliveryModal').on('hidden.bs.modal', function () {
            $(this).find('.modal-title .copy-from').remove();
        });

        // ── คัดลอกใบนำส่งเทียบสี (CM) ──
        function copyColorMatching(id) {
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/" + encodeURIComponent(id),
                success: function(row) {
                    resetColorMatchingForm();          // โหมด create + ซ่อนปุ่มลบ
                    fillForm('#form_color_matching', row);
                    // ล้างเลขที่ใบ + ความคืบหน้าของใบเดิม · วันที่ส่งเทียบสี = วันนี้
                    fillForm('#form_color_matching', {
                        SendNo: '', DsendT: todayYmd(),
                        startdate: null, SampleDate: null, ReadyDate: null, TNDate: null, RminWating: '',
                        cancel: 0, CancalRes: '',   // ใบใหม่ไม่ยกเลิก (16/12/2569)
                    });
                    $('#form_color_matching [name="_mode"]').val('create');
                    $('#form_color_matching [name="_pk"]').val('');
                    setCopyBadge('#colorMatchingModal', row.SendNo);
                    cmEditing = true;                  // กัน show.bs.modal reset ค่าที่เพิ่งเติม
                    $('#colorMatchingModal').one('shown.bs.modal', function () {
                        $('#form_color_matching [name="SendNo"]').trigger('focus');
                    }).modal('show');
                },
                error: function() { Swal.fire('ไม่พบข้อมูล', '', 'error'); }
            });
        }

        // ── คัดลอกใบส่ง ต.ย. (SD) — คงเลขที่ใบนำส่งเทียบสี (อ้างอิง) ไว้ ──
        function copySampleDelivery(id) {
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/" + encodeURIComponent(id),
                success: function(row) {
                    resetSampleDeliveryForm();
                    fillForm('#form_sample_delivery', row);
                    $('#form_sample_delivery [name="SendNo"]').val(row.SendNo ?? '');
                    // ล้างเลขที่ใบ + ค่าที่ผูกกับใบเดิม (ใบรายงานผล · Lot · เบอร์/Lot ที่ลูกค้าอนุมัติ · ยกเลิก) · วันที่เบิก = วันนี้
                    fillForm('#form_sample_delivery', {
                        Testno: '', TestDate: todayYmd(), rptno: '', lotno: '',
                        CodeNo: '', ApprovedLot: '', cancel: 0, CancalRes: '',
                    });
                    $('#form_sample_delivery [name="_mode"]').val('create');
                    $('#form_sample_delivery [name="_pk"]').val('');
                    setCopyBadge('#sampleDeliveryModal', row.Testno);
                    sdEditing = true;
                    $('#sampleDeliveryModal').one('shown.bs.modal', function () {
                        $('#form_sample_delivery [name="Testno"]').trigger('focus');
                    }).modal('show');
                },
                error: function() { Swal.fire('ไม่พบข้อมูล', '', 'error'); }
            });
        }

        // ────────────────────────────────────────────────────────
        //  ผลการทดสอบตัวอย่างสี (ของใบส่ง ต.ย. แต่ละใบ) — 10/08/2569
        //  บันทึกลง testmain: TyResp (ตัวเลือก) / Resp (ระบุ) / Respdate (วันที่ทราบผล)
        // ────────────────────────────────────────────────────────

        // ตัวเลือกจาก config/color_matching.php — ใช้แสดงข้อความบอกใบ้ใต้ช่อง "ระบุ"
        const TR_OPTIONS = @json(config('color_matching.test_result_options', []));

        // แสดงวันที่แบบ d/m/Y จากค่า 'Y-m-d H:i:s' ที่ได้จาก JSON
        function trShowDate(val) {
            if (!val) return '—';
            const p = String(val).substring(0, 10).split('-');
            return p.length === 3 ? (p[2] + '/' + p[1] + '/' + p[0]) : String(val);
        }

        function trShowText(val) {
            const s = (val === null || val === undefined) ? '' : String(val).trim();
            return s === '' ? '—' : s;
        }

        // เปิดฟอร์มผลการทดสอบของใบส่ง ต.ย. (by id) — โหลด record มาเติมแล้วเปิด modal
        function viewTestResult(id) {
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/" + encodeURIComponent(id),
                success: function(row) {
                    const $f = $('#form_test_result');
                    $f[0].reset();
                    $f.find('[name="_pk"]').val(row.id);

                    // ── ส่วนอ่านอย่างเดียว (ข้อมูลใบส่ง ต.ย.) ──
                    $('#tr_Testno').text(trShowText(row.Testno));
                    $('#tr_SendNo').text(trShowText(row.SendNo));
                    $('#tr_TestDate').text(trShowDate(row.TestDate));
                    $('#tr_custno').text(trShowText(row.custno));
                    $('#tr_custname').text(trShowText(row.custname));
                    $('#tr_sale').text(trShowText(row.sale));
                    $('#tr_TestDesc').text(trShowText(row.TestDesc));
                    $('#tr_Wage').text(trShowText(row.Wage));

                    // ── ส่วนกรอก (ผลการทดสอบ) ──
                    // TyResp ว่าง/ไม่รู้จัก → default เป็น '0' (ยังไม่ตอบ) เหมือนฟอร์ม Access เดิม
                    let ty = (row.TyResp === null || row.TyResp === undefined) ? '' : String(row.TyResp).trim();
                    if (!TR_OPTIONS.hasOwnProperty(ty)) ty = '0';
                    $f.find('[name="TyResp"][value="' + ty + '"]').prop('checked', true);

                    $f.find('[name="Resp"]').val(row.Resp ?? '');

                    // วันที่ทราบผล — flatpickr ต้องระบุ format ของ string ที่ส่งไป
                    const $dt = $f.find('[name="Respdate"]');
                    const fp  = $dt[0]._flatpickr;
                    if (row.Respdate) {
                        if (fp) fp.setDate(String(row.Respdate).substring(0, 10), false, 'Y-m-d');
                        else    $dt.val(String(row.Respdate).substring(0, 10));
                    } else {
                        if (fp) fp.clear();
                        else    $dt.val('');
                    }

                    trUpdateHint();
                    $('#testResultModal').modal('show');
                },
                error: function() {
                    Swal.fire('ไม่พบข้อมูล', '', 'error');
                }
            });
        }

        // ข้อความบอกใบ้ใต้ช่อง "ระบุ" — เปลี่ยนตามตัวเลือกที่เลือกอยู่
        function trUpdateHint() {
            const code = $('#form_test_result [name="TyResp"]:checked').val();
            const opt  = code ? TR_OPTIONS[code] : null;

            // บอกใบ้ใต้ช่องเท่านั้น — ไม่ใส่ placeholder ในช่องกรอก
            if (opt && opt.specify) {
                $('#tr_resp_hint').text(opt.hint || 'ระบุรายละเอียดเพิ่มเติม').addClass('text-danger');
            } else {
                $('#tr_resp_hint').text('ตัวเลือกนี้ไม่ต้องระบุเพิ่ม (กรอกได้ถ้าต้องการบันทึกหมายเหตุ)').removeClass('text-danger');
            }
        }

        // เลือกผลการทดสอบ → อัปเดตข้อความบอกใบ้ + ถ้ายังไม่เคยลงวันที่ทราบผล ให้ใส่วันนี้ให้
        // (ยกเว้น "ยังไม่ตอบ" ซึ่งยังไม่ถือว่าทราบผล)
        $('#form_test_result').on('change', '[name="TyResp"]', function () {
            trUpdateHint();

            const $dt = $('#form_test_result [name="Respdate"]');
            if ($(this).val() !== '0' && !$dt.val()) {
                const fp = $dt[0]._flatpickr;
                if (fp) fp.setDate(new Date(), false);
                else    $dt.val('');
            }
        });

        // บันทึกผลการทดสอบ → POST /result/{id} (แตะเฉพาะ TyResp/Resp/Respdate)
        $('#form_test_result').on('submit', function(event) {
            event.preventDefault();

            const pk = $(this).find('[name="_pk"]').val();
            if (!pk) { Swal.fire('ไม่พบใบส่ง ต.ย.', '', 'error'); return; }

            const fd = new FormData(this);
            fd.append('_token', CSRF);

            $.ajax({
                url: '{{$page_url}}/result/' + encodeURIComponent(pk),
                type: 'POST', data: fd,
                contentType: false, processData: false,
                success: function(resp) {
                    if (resp && resp.ok) {
                        Swal.fire({ title: 'บันทึกผลการทดสอบเรียบร้อย', icon: 'success', heightAuto: false });
                        $('#testResultModal').modal('hide');
                        loadData(page);
                    } else {
                        Swal.fire({ title: 'เกิดข้อผิดพลาด', text: resp.error ?? '', icon: 'error', heightAuto: false });
                    }
                },
                error: function(xhr) {
                    Swal.fire({ title: 'เกิดข้อผิดพลาด', text: xhr.responseJSON?.error ?? '', icon: 'error', heightAuto: false });
                }
            });
        });

        // กด Enter ในช่อง "ระบุ" ไม่ให้ submit ทันที (ให้กดปุ่มตกลงเอง)
        $('#form_test_result').on('keydown', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                e.preventDefault();
            }
        });

        // ── ลบ record testmain (CM/SD) — ยืนยันก่อน แล้ว POST ไป /delete/{id} ──
        // เรียกจากปุ่มลบใน footer ของ form (โหมดแก้ไข) — modalSel = modal ที่ต้องปิดเมื่อลบสำเร็จ
        // isCm = ใบนำส่งเทียบสี → ใบส่ง ต.ย. ที่ SendNo เดียวกันถูกลบด้วย (10/11/2569)
        function deleteRow(id, label, modalSel, isCm) {
            const name = label ? String(label) : '#' + id;
            Swal.fire({
                title: 'ยืนยันการลบ?',
                html: 'ต้องการลบรายการ <strong>' + $('<div>').text(name).html() + '</strong> ใช่หรือไม่?'
                    + (isCm ? '<br><span class="text-danger">ใบส่ง ต.ย. ทั้งหมดของใบเทียบสีนี้จะถูกลบด้วย</span>' : '')
                    + '<br><small class="text-muted">การลบไม่สามารถกู้คืนได้</small>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'ลบ',
                confirmButtonColor: '#d33',
                cancelButtonText: 'ยกเลิก',
                // Swal เปิดซ้อนบน modal → กัน bootstrap ปรับความสูง body จนหน้ากระตุก
                heightAuto: false
            }).then((result) => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: "{{$page_url}}/delete/" + encodeURIComponent(id),
                    type: 'POST',
                    data: { _token: CSRF },
                    success: function(resp) {
                        if (resp && resp.ok) {
                            if (modalSel) $(modalSel).modal('hide');
                            Swal.fire({ title: 'ลบเรียบร้อย', icon: 'success', heightAuto: false,
                                text: resp.deleted_sd > 0 ? 'ลบใบส่ง ต.ย. ด้วย ' + resp.deleted_sd + ' ใบ' : '' });
                            loadData(page);
                        } else {
                            Swal.fire({ title: 'เกิดข้อผิดพลาด', text: resp.error ?? '', icon: 'error', heightAuto: false });
                        }
                    },
                    error: function(xhr) {
                        Swal.fire({ title: 'เกิดข้อผิดพลาด', text: xhr.responseJSON?.error ?? '', icon: 'error', heightAuto: false });
                    }
                });
            });
        }

        // ปุ่มลบใน footer ของหน้ารายละเอียด (detail.blade.php) — เนื้อหาอาจอยู่ใน modal ชั้น 1 หรือ ชั้น 2
        // ลบสำเร็จ → ปิดทั้งสองชั้น (ชั้น 1 อาจเป็นใบ CM ที่ลิสต์ใบ ต.ย. ซึ่งเพิ่งถูกลบไป — ข้อมูลจะค้าง)
        function deleteFromDetail(id, label, isCm) {
            deleteRow(id, label, '#detailModal2, #detailModal', isCm);
        }

        // ปุ่มลบใน footer ของ form (id/label ถูกผูกไว้ตอนเปิด modal โหมดแก้ไข)
        $('#btn_delete_cm').on('click', function () {
            deleteRow($(this).data('id'), $(this).data('label'), '#colorMatchingModal', true);
        });
        $('#btn_delete_sd').on('click', function () {
            deleteRow($(this).data('id'), $(this).data('label'), '#sampleDeliveryModal');
        });

        // ────────────────────────────────────────────────────────
        //  ดูรายละเอียด (อ่านอย่างเดียว) — โหลด HTML จาก server (CM/SD ต่างกัน)
        //  เนื้อหา render ที่ color-matching/detail.blade.php
        // ────────────────────────────────────────────────────────
        // โหลดรายละเอียดเข้า dialog/modal ที่ระบุ (ใช้ซ้ำทั้งชั้น 1 และชั้น 2)
        function loadDetailInto(id, viewSel, modalSel) {
            $(viewSel).html('<div class="modal-content rounded-0"><div class="modal-body text-center py-5 text-muted">'
                + '<div class="spinner-border spinner-border-sm me-2"></div>กำลังโหลดข้อมูล...</div></div>');
            $(modalSel).modal('show');
            $.ajax({
                type: "GET",
                url: "{{$page_url}}/detail/" + encodeURIComponent(id),
                success: function(html) { $(viewSel).html(html); },
                error: function() {
                    Swal.fire('ไม่พบข้อมูล', '', 'error');
                    $(modalSel).modal('hide');
                }
            });
        }

        // ชั้น 1 — เปิดจากปุ่มในตาราง
        function viewDetail(id)  { loadDetailInto(id, '#detailView',  '#detailModal');  }

        // ปุ่มดินสอในตาราง "ใบส่ง ต.ย. ให้ลูกค้า" ของหน้า View ใบนำส่งเทียบสี (29/10/2569)
        // → เปิดฟอร์มแก้ไขใบส่ง ต.ย. ซ้อนบนหน้า View · บันทึกแล้วโหลดหน้า View ใหม่ (ไม่ให้ค่าในตารางค้าง)
        let sdReturnDetail = null;   // id ของใบนำส่งเทียบสีที่ต้องโหลดหน้า View ใหม่หลังบันทึก
        function editSdFromDetail(sdId, cmId) {
            sdReturnDetail = cmId;
            viewSampleDelivery(sdId);
        }
        $('#sampleDeliveryModal').on('hidden.bs.modal', function () { sdReturnDetail = null; });
        // ชั้น 2 — เปิดจากปุ่ม "ดู" ของใบส่ง ต.ย. ในรายละเอียด CM (ซ้อนทับ ชั้น 1 ยังอยู่)
        function viewDetail2(id) { loadDetailInto(id, '#detailView2', '#detailModal2'); }

        // ── จัดการ modal ซ้อนชั้น: เพิ่ม z-index ให้ตัวที่เปิดทีหลังอยู่บนสุด ──
        // (กัน backdrop ของชั้น 2 ไปบังจน UI งง และให้ชั้น 1 ยังเห็นอยู่ข้างหลัง)
        $(document).on('show.bs.modal', '.modal', function () {
            var zIndex = 1040 + (10 * $('.modal:visible').length);
            $(this).css('z-index', zIndex);
            setTimeout(function () {
                $('.modal-backdrop:not(.modal-stack)')
                    .css('z-index', zIndex - 1).addClass('modal-stack');
            }, 0);
        });
        // ปิดชั้นบนแล้ว ถ้ายังมี modal อื่นเปิดอยู่ → คง scroll-lock ของ body ไว้
        $(document).on('hidden.bs.modal', '.modal', function () {
            if ($('.modal:visible').length) $('body').addClass('modal-open');
        });

        // เติม field ของ form ด้วย JSON record
        function fillForm(formSelector, row) {
            Object.keys(row).forEach(function(col) {
                // select multiple ใช้ชื่อแบบ array ("ChemSafety[]") — หาแบบตรงตัวก่อน ไม่เจอค่อยหาแบบ array
                let $input = $(formSelector + ' [name="' + col + '"]');
                if ($input.length === 0) $input = $(formSelector + ' select[name="' + col + '[]"]');
                if ($input.length === 0) return;

                const val = row[col];

                // เม็ดพลาสติกที่ใช้เทียบสี — checkbox ค่าเป็นข้อความ ไม่ใช่ 0/1
                if (col === 'ResinSource') {
                    $('.cm-resin-source').each(function () { this.checked = this.value === val; });
                    syncCustResinKg();
                    return;
                }

                if ($input.is(':checkbox')) {
                    $input.prop('checked', val != null && val !== '' && val != 0);   // -1 จากระบบเดิม = ติ๊ก (16/12/2569)
                    return;
                }

                // flatpickr: setDate() ต้องระบุ format ของ string ที่ส่งไป ('Y-m-d') เป็น argument ที่ 3
                // ไม่งั้น flatpickr จะ parse ด้วย dateFormat ของตัวเอง (d/m/Y) แล้วได้วันที่มั่ว
                if ($input.hasClass('flatpickr-date')) {
                    const fp = $input[0]._flatpickr;
                    if (val) {
                        if (fp) fp.setDate(String(val).substring(0, 10), false, 'Y-m-d');
                        else    $input.val(String(val).substring(0, 10));
                    } else {
                        if (fp) fp.clear();
                        else    $input.val('');
                    }
                    return;
                }

                // select (รวม select2 ที่ต้อง trigger change เพื่อ refresh UI)
                if ($input.is('select')) {
                    // เลือกได้หลายค่า (เช่น ChemSafety) — DB เก็บรวมในคอลัมน์เดียวคั่นด้วย ", " (29/08/2569)
                    if ($input.prop('multiple')) {
                        const vals = String(val ?? '').split(',')
                            .map(function (s) { return s.trim(); })
                            .filter(function (s) { return s !== ''; });
                        // ค่าที่ผู้ใช้เคยพิมพ์เอง (tag) ยังไม่มีใน option → เพิ่มให้ กันค่าหาย
                        vals.forEach(function (v) {
                            const exists = $input.find('option').filter(function () { return this.value === v; }).length > 0;
                            if (!exists) $input.append($('<option>', { value: v, text: v, 'data-select2-tag': 'true' }));
                        });
                        $input.val(vals).trigger('change.select2');
                        return;
                    }

                    const sv = val ?? '';
                    // ถ้าค่าใน DB ไม่มีใน option (เช่น variant ของ pop) → เพิ่ม option ชั่วคราว กันค่าหาย
                    if (sv !== '' && $input.find('option').filter(function () { return this.value === String(sv); }).length === 0) {
                        $input.append(new Option(sv, sv, true, true));
                    }
                    $input.val(sv).trigger('change.select2');
                    return;
                }

                // ช่องตัวเลขแบบใส่คอมมา (js-comma) → จัดรูปแบบก่อนเติม
                if ($input.hasClass('js-comma')) {
                    $input.val(commaFmt(val, commaDecimals($input)));
                    return;
                }

                $input.val(val ?? '');
            });
            if (typeof syncCmCancelReq === 'function') syncCmCancelReq();   // * สาเหตุยกเลิก (16/12/2569)
        }

        // Submit ใบนำส่งเทียบสี (CM)
        // ยกเลิกใบนำส่งเทียบสี: ติ๊กแล้วโชว์ * ที่สาเหตุ (16/12/2569)
        function syncCmCancelReq() {
            $('#form_color_matching .cm-cancel-req').toggleClass('d-none', !$('#cm_cancel').is(':checked'));
        }
        $(document).on('change', '#cm_cancel', syncCmCancelReq);

        $('#form_color_matching').on('submit', function(event) {
            event.preventDefault();
            if (!this.checkValidity()) { this.reportValidity(); return; }

            // ติ๊กยกเลิกแล้วต้องกรอกสาเหตุ (server ตรวจซ้ำ)
            if ($('#cm_cancel').is(':checked') && !$.trim($(this).find('[name="CancalRes"]').val())) {
                Swal.fire({ icon: 'warning', title: 'กรุณากรอกสาเหตุที่ยกเลิก' })
                    .then(() => $(this).find('[name="CancalRes"]').trigger('focus'));
                return;
            }

            const mode = $(this).find('[name="_mode"]').val();
            const pk   = $(this).find('[name="_pk"]').val();
            const isEdit = mode === 'edit' && pk;

            Swal.fire({
                title: 'ยืนยันการดำเนินการ?',
                text: isEdit ? 'บันทึกการแก้ไขใบนำส่งเทียบสี?' : 'สร้างใบนำส่งเทียบสีใหม่?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'ตกลง',
                cancelButtonText: 'ยกเลิก'
            }).then((result) => {
                if (!result.isConfirmed) return;

                stripCommaFields(this);          // ถอดคอมมาออกจากช่อง js-comma ก่อนส่ง
                const fd = new FormData(this);
                fd.append('_token', CSRF);

                const url = isEdit
                    ? '{{$page_url}}/update/' + encodeURIComponent(pk)
                    : '{{$page_url}}/insert';

                $.ajax({
                    url: url, type: 'POST', data: fd,
                    contentType: false, processData: false,
                    success: function(resp) {
                        if (resp && resp.ok) {
                            Swal.fire(isEdit ? 'แก้ไขเรียบร้อย' : 'เพิ่มเรียบร้อย', '', 'success');
                            $('#colorMatchingModal').modal('hide');
                            loadData(page);
                        } else {
                            cmErrorAlert(resp.error ?? '');
                        }
                    },
                    error: function(xhr) {
                        cmErrorAlert(xhr.responseJSON?.error ?? '');
                    }
                });
            });
        });

        // Submit ใบส่ง ต.ย. (SD) — update/insert row testmain (อ้างอิงด้วย id)
        $('#form_sample_delivery').on('submit', function(event) {
            event.preventDefault();
            if (!this.checkValidity()) { this.reportValidity(); return; }

            const pk = $(this).find('[name="_pk"]').val();

            // มี id (_pk) → แก้ไข; ไม่มี → สร้างใหม่
            const isUpdate = !!pk;
            // สร้างใหม่: 1 แถวในตารางรายการตัวอย่าง = 1 ใบ (ไม่มีแถวที่กรอก = สร้าง 1 ใบตามเดิม)
            const sdItems = isUpdate ? [] : sdItemsCollect();

            // Lot No. ที่ถูกทำเครื่องหมายว่าซ้ำ → ยังไม่ให้บันทึก (server ตรวจอีกชั้น)
            const $badLot = $('#sd_items_body [data-f="lotno"].is-invalid');
            if ($badLot.length) {
                Swal.fire('Lot No. ซ้ำ', $badLot.first().siblings('.sd-lot-msg').text(), 'warning');
                $badLot.first().trigger('focus');
                return;
            }

            // แก้ไข + ใบเทียบสีนี้มีใบส่ง ต.ย. ใบอื่นด้วย → ให้เลือกแก้ใบเดียว หรือทุกใบ (29/10/2569)
            // ทุกใบ = ช่องอื่นตามใบนี้ แต่ รายละเอียด / Resin / PHR / Lot No. ของใครของมัน (server ไม่ทับ)
            const siblings = isUpdate ? ($(this).data('sdSiblings') || 0) : 0;
            const askScope = siblings > 0;

            Swal.fire(askScope ? {
                title: 'แก้ไขใบส่ง ต.ย.',
                html: 'ใบเทียบสีนี้มีใบส่ง ต.ย. อีก <b>' + siblings + '</b> ใบ<br>ต้องการบันทึกการแก้ไขกับใบไหน?'
                    + '<div class="small text-muted mt-2">เลือก "ทุกใบ" — รายละเอียด / Resin (Match) / PHR / Lot No. ของแต่ละใบไม่ถูกเปลี่ยน</div>',
                icon: 'question',
                showCancelButton: true,
                showDenyButton: true,
                confirmButtonText: 'เฉพาะใบนี้',
                denyButtonText: 'ทุกใบ (' + (siblings + 1) + ' ใบ)',
                cancelButtonText: 'ยกเลิก',
                denyButtonColor: '#6c5ce7',
            } : {
                title: 'ยืนยันการดำเนินการ?',
                text: sdItems.length > 1
                    ? 'สร้างใบส่ง ต.ย. ให้ลูกค้า ' + sdItems.length + ' ใบ?'
                    : 'บันทึกใบส่ง ต.ย. ให้ลูกค้า?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'ตกลง',
                cancelButtonText: 'ยกเลิก'
            }).then((result) => {
                if (!result.isConfirmed && !result.isDenied) return;
                const applyAll = askScope && result.isDenied;

                // ⚠ TODO(ชั่วคราว): SD create ที่ยังไม่กรอก SendNo อ้างอิง — gen เลขชั่วคราวให้ insert ผ่านก่อน
                // SendNo เป็น varchar(12) → ('SD' + 10 หลักท้ายของ timestamp = 12 ตัว)
                if (!isUpdate && !$('#form_sample_delivery [name="SendNo"]').val()) {
                    $('#form_sample_delivery [name="SendNo"]').val('SD' + String(Date.now()).slice(-10));
                }

                stripCommaFields(this);          // ถอดคอมมาออกจากช่อง js-comma ก่อนส่ง (เช่น น้ำหนัก Wage)
                const fd = new FormData(this);
                fd.append('_token', CSRF);
                if (sdItems.length) fd.append('sd_items', JSON.stringify(sdItems));
                if (applyAll) fd.append('apply_all', '1');

                const url = isUpdate
                    ? '{{$page_url}}/update/' + encodeURIComponent(pk)
                    : '{{$page_url}}/insert';

                $.ajax({
                    url: url, type: 'POST', data: fd,
                    contentType: false, processData: false,
                    success: function(resp) {
                        if (resp && resp.ok) {
                            Swal.fire(resp.created > 1 ? 'สร้างใบส่ง ต.ย. ' + resp.created + ' ใบเรียบร้อย'
                                : (resp.updated > 1 ? 'แก้ไขใบส่ง ต.ย. ' + resp.updated + ' ใบเรียบร้อย' : 'บันทึกเรียบร้อย'), '', 'success');
                            // แก้จากหน้า View ใบนำส่งเทียบสี → โหลดหน้า View ใหม่ (อ่านค่าก่อน hide ล้าง sdReturnDetail)
                            const backTo = sdReturnDetail;
                            $('#sampleDeliveryModal').modal('hide');
                            if (backTo && $('#detailModal').is(':visible')) loadDetailInto(backTo, '#detailView', '#detailModal');
                            loadData(page);
                        } else {
                            cmErrorAlert(resp.error ?? '');
                        }
                    },
                    error: function(xhr) {
                        cmErrorAlert(xhr.responseJSON?.error ?? '');
                    }
                });
            });
        });

        // กด Enter ในช่องกรอก ไม่ต้อง submit ฟอร์ม (ยกเว้น textarea)
        $('#form_color_matching, #form_sample_delivery').on('keydown', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                e.preventDefault();
            }
        });

        // ────────────────────────────────────────────────────────
        //  รายงาน (29/10/2569 ตามที่ผู้ใช้สั่ง) — ปุ่มเดียว: เลือกรายงาน → กรอกเงื่อนไข → ออกรายงาน
        //  fields = ช่องที่ใช้ (data-rp-field) · required = ช่องบังคับกรอก · from = ค่าเริ่มต้นของ "จากวันที่"
        //  (year = ต้นปี · month = ต้นเดือน) · "ถึงวันที่" เริ่มต้น = วันนี้ · endpoint/param เดิมทั้งหมด
        // ────────────────────────────────────────────────────────
        var RP_REPORTS = {
            sample:   { url: 'sample-report-pdf',   fields: ['custno', 'from', 'to'], required: 'custno', from: 'year' },
            withdraw: { url: 'sample-withdraw-pdf', fields: ['custno', 'from', 'to'], required: 'custno', from: 'year' },
            sale:     { url: 'sale-withdraw-pdf',   fields: ['sale', 'from', 'to'],   required: 'sale',   from: 'year' },
            send:     { url: 'send-record-pdf',     fields: ['from', 'to'], from: 'month' },
            pending:  { url: 'pending-pdf',         fields: ['to'] },
            match:    { url: 'match-report-pdf',    fields: ['from', 'to'], from: 'year', fromLabel: 'ตั้งแต่วันที่' },
            // ช่วงวันที่เบิกตัวอย่าง · ค่าเริ่มต้น = เดือนก่อนหน้าทั้งเดือน (กระดาษเดิม "เรียกข้อมูลย้อนหลัง 1 เดือน") (30/10/2569)
            followup: { url: 'follow-up-pdf',       fields: ['from', 'to'], from: 'prev_month', fromLabel: 'จากวันที่เบิก' },
        };
        var rpFpFrom = null, rpFpTo = null, srCustTimer = null;

        function reportOpen(){
            if (!rpFpFrom) {
                var opt = { dateFormat: 'd/m/Y', allowInput: true, disableMobile: true, static: true };
                rpFpFrom = flatpickr('#rp_from', opt);
                rpFpTo   = flatpickr('#rp_to', opt);
            }
            $('#reportModal').modal('show');
        }

        function reportSelected(){
            return RP_REPORTS[$('input[name="rp_type"]:checked').val()] || null;
        }

        // เลือกรายงาน → แสดงเฉพาะช่องที่ใช้ + ตั้งวันที่เริ่มต้นของรายงานนั้น
        $(document).on('change', 'input[name="rp_type"]', function(){
            var r = reportSelected();
            if (!r) return;
            $('#rp_hint').addClass('d-none');
            $('#rp_fields').removeClass('d-none');
            $('#rp_print').prop('disabled', false);
            $('[data-rp-field]').each(function(){
                $(this).toggleClass('d-none', r.fields.indexOf($(this).data('rp-field')) === -1);
            });
            $('#rp_from_label').text(r.fromLabel || 'จากวันที่');

            var now = new Date();
            if (r.from === 'month') rpFpFrom.setDate(new Date(now.getFullYear(), now.getMonth(), 1));
            else if (r.from === 'year') rpFpFrom.setDate(new Date(now.getFullYear(), 0, 1));
            if (r.from === 'prev_month') {
                rpFpFrom.setDate(new Date(now.getFullYear(), now.getMonth() - 1, 1));
                rpFpTo.setDate(new Date(now.getFullYear(), now.getMonth(), 0));     // วันสุดท้ายของเดือนก่อน
            } else {
                rpFpTo.setDate(now);
            }

            if (r.required === 'custno') $('#sr_custno').trigger('focus').select();
            else if (r.required === 'sale') $('#sl_sale').trigger('focus').select();
        });

        function reportPrint(){
            var r = reportSelected();
            if (!r) {
                Swal.fire({ icon: 'warning', title: 'กรุณาเลือกรายงาน', target: '#reportModal', heightAuto: false });
                return;
            }
            var q = {};
            if (r.fields.indexOf('custno') !== -1) q.custno = $.trim($('#sr_custno').val());
            if (r.fields.indexOf('sale') !== -1)   q.sale   = $.trim($('#sl_sale').val());
            if (r.fields.indexOf('from') !== -1)   q.date_from = $('#rp_from').val();
            if (r.fields.indexOf('to') !== -1)     q.date_to   = $('#rp_to').val();

            if (r.required === 'custno' && !q.custno) {
                Swal.fire({ icon: 'warning', title: 'กรุณากรอกรหัสลูกค้า', target: '#reportModal', heightAuto: false });
                return;
            }
            if (r.required === 'sale' && !q.sale) {
                Swal.fire({ icon: 'warning', title: 'กรุณากรอกรหัสพนักงานขาย', target: '#reportModal', heightAuto: false });
                return;
            }
            window.open('{{ url('color-matching') }}/' + r.url + '?' + $.param(q), '_blank');
        }

        // Enter ในช่องรหัส = ออกรายงาน
        $(document).on('keydown', '#sr_custno, #sl_sale', function(e){
            if (e.key === 'Enter') { e.preventDefault(); reportPrint(); }
        });
        // แสดงชื่อลูกค้าใต้ช่องรหัส (endpoint customer/{code} ตัวเดิมของหน้านี้)
        $(document).on('input', '#sr_custno', function(){
            var code = $.trim(this.value);
            clearTimeout(srCustTimer);
            $('#sr_custname').text('').removeClass('text-danger');
            if (!code) return;
            srCustTimer = setTimeout(function(){
                $.get('{{ url('color-matching/customer') }}/' + encodeURIComponent(code), function(res){
                    if ($.trim($('#sr_custno').val()) !== code) return;
                    if (res && res.found) $('#sr_custname').text(res.name || '');
                    else $('#sr_custname').text('ไม่พบรหัสลูกค้านี้').addClass('text-danger');
                });
            }, 350);
        });
</script>
</body>

</html>
