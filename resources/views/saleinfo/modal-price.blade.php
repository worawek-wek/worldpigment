{{-- ═══════════════════════════════════════════════════════════════════ --}}
{{-- Modal: กำหนดราคา (ราคาสินค้าต่อลูกค้า)                                --}}
{{-- Trigger: data-bs-target="#saleinfoModal" (สร้าง) / viewSaleinfo(id) (แก้ไข) --}}
{{-- โครงช่องอ้างอิงจากจอเก่า (Access) — ปลายทางคือตาราง uprice            --}}
{{-- 06/10/2569: เปลี่ยนช่องกรอกเป็น "label อยู่ซ้าย ต่อด้วยช่องกรอก" แบบฟอร์ม Order --}}
{{--   (โครง .of-form / .of-row / .of-ctl — CSS กลางใน layout/inc_header)     --}}
{{--   กล่อง "คำนวนราคา" และตารางประวัติ คงผังเดิม                            --}}
{{-- ═══════════════════════════════════════════════════════════════════ --}}
<div class="modal modalHeadDecor fade" id="saleinfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">

            <!-- Header -->
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="ti ti-tag me-1"></i>
                    กำหนดราคา
                </h5>                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <form id="form_saleinfo" enctype="multipart/form-data">
                @csrf
                {{-- _mode = 'create' หรือ 'edit' (set by JS ตอนเปิด modal) --}}
                <input type="hidden" name="_mode" value="create">
                {{-- _pk = id ของแถวที่กำลังแก้ไข --}}
                <input type="hidden" name="_pk" value="">

                <!-- Body -->
                <div class="modal-body px-5 py-4" style="background-color: #f8f9fb;">

                    <div class="card shadow-sm mb-3"
                        style="border: 1px solid #f0dfc0; border-bottom-width: 0;">

                        <div class="card-header py-2 px-3 d-flex align-items-center"
                            style="background-color: #fdf3e3; border-bottom: 2px solid #E08A1E; border-radius: 0.375rem 0.375rem 0 0;">
                            <h6 class="mb-0 fw-semibold" style="color: #7a4d05;">
                                <i class="ti ti-tag me-1"></i>
                                ราคาสินค้าของลูกค้า
                            </h6>
                        </div>

                        {{-- of-form = ฟอร์มแบบกระชับ label ซ้าย (06/10/2569) — กลุ่มล่างสุดตั้ง --of-lw กว้างกว่าเพราะ label ยาว --}}
                        <div class="card-body p-4 of-form">

                            {{-- ─── กลุ่ม: ลูกค้า / สินค้า ─── --}}
                            <div class="mb-4 pb-3 border-bottom">
                                <div class="d-flex align-items-center mb-3 ps-2"
                                    style="border-left: 3px solid #E08A1E;">
                                    <i class="ti ti-user-circle me-2" style="color: #b26a09;"></i>
                                    <span class="fw-semibold" style="font-size: 0.95rem; color: #b26a09;">
                                        ลูกค้า และสินค้า
                                    </span>
                                </div>

                                <div class="row g-3">
                                    {{-- ซ้าย: ช่องกรอก --}}
                                    <div class="col-lg-7">
                                        {{-- ตัวอย่างในวงเล็บลงบรรทัดที่ 2 ของ label (d-block) --}}
                                        <div class="row gx-3 gy-2">
                                            <div class="col-md-5 of-row">
                                                <label class="form-label">รหัสลูกค้า <span class="text-muted fw-normal d-block">(เช่น 41008)</span></label>
                                                <div class="of-ctl">
                                                    <input type="text" name="CustNo" maxlength="5" class="form-control" required>
                                                </div>
                                            </div>
                                            <div class="col-md-7 of-row">
                                                <label class="form-label text-danger">
                                                    <i class="ti ti-asterisk-simple"></i>
                                                    ชื่อสินค้า <span class="text-muted fw-normal d-block">(เช่น CP8462B)</span>
                                                </label>
                                                <div class="of-ctl">
                                                    <input type="text" name="st_code" maxlength="17" class="form-control" required>
                                                </div>
                                            </div>
                                            <div class="col-md-7 offset-md-5 of-row">
                                                <label class="form-label">รหัสสินค้า <span class="text-muted fw-normal d-block">(เช่น CP8462B)</span></label>
                                                <div class="of-ctl">
                                                    <input type="text" name="ITEMNO" maxlength="17" class="form-control">
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- ขวา: ข้อมูลลูกค้า (อ่านอย่างเดียว — auto-fill จากรหัสลูกค้า) --}}
                                    <div class="col-lg-5">
                                        <div class="p-3 rounded h-100" style="background-color: #f4f5f7; border: 1px solid #e3e5ea;">
                                            <div class="d-flex align-items-center justify-content-between mb-2">
                                                <span class="small fw-semibold text-muted">ข้อมูลลูกค้า</span>
                                                <span id="saleinfo_cust_group" class="badge bg-label-secondary d-none">ในเครือ</span>
                                            </div>
                                            <div class="row g-2">
                                                <div class="col-4 small text-muted">code</div>
                                                <div class="col-8 small fw-medium" id="saleinfo_cust_code">—</div>
                                                <div class="col-4 small text-muted">NAME</div>
                                                <div class="col-8 small fw-medium" id="saleinfo_cust_name">—</div>
                                                <div class="col-4 small text-muted">ROAD</div>
                                                <div class="col-8 small fw-medium" id="saleinfo_cust_road">—</div>
                                                <div class="col-4 small text-muted">เงื่อนไข</div>
                                                <div class="col-8 small fw-medium" id="saleinfo_cust_term">—</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ─── กลุ่ม: ราคา ─── --}}
                            <div class="mb-4 pb-3 border-bottom">
                                <div class="d-flex align-items-center mb-3 ps-2"
                                    style="border-left: 3px solid #E08A1E;">
                                    <i class="ti ti-currency-baht me-2" style="color: #b26a09;"></i>
                                    <span class="fw-semibold" style="font-size: 0.95rem; color: #b26a09;">
                                        ราคา
                                    </span>
                                </div>

                                {{-- ไม่ใส่ align-items-end แล้ว (07/09/2569) — label ของช่องราคายาว 2 บรรทัดได้
                                     ถ้าจัดชิดล่างจะดัน label+input ของช่องวันที่หลุดลงไปไม่ตรงหัวแถว --}}
                                <div class="row gx-3 gy-2">
                                    {{-- ถอดช่อง "วันที่แจ้งปรับ" (NotifyDate) และ "MOQ (kg)" ออกตามที่ผู้ใช้สั่ง (07/09/2569)
                                         ทั้งคู่เป็นช่อง wip ที่ `uprice` ไม่มีคอลัมน์รองรับ จึงไม่เคยถูกบันทึก --}}
                                    {{-- 06/10/2569: col-md-3 → col-md-4 เพราะ label ย้ายมากินที่ด้านซ้าย --}}
                                    <div class="col-md-4 of-row">
                                        <label class="form-label">วันที่เริ่มซื้อ <span class="text-muted fw-normal d-block">(วว/ดด/ปปปป)</span></label>
                                        <div class="of-ctl">
                                            <input type="text" name="DATE" class="form-control flatpickr-date">
                                        </div>
                                    </div>
                                    {{-- คงความกว้าง col-md-3 ตามเดิม — ครึ่งแถวทำให้ช่องกรอกตัวเลขยาวเกินจำเป็น
                                         (06/10/2569: เป็น col-md-4 แล้ว — ช่องกรอกจริงยังกว้างพอ ๆ กับเดิมเพราะหัก label ออก) --}}
                                    <div class="col-md-4 of-row">
                                        <label class="form-label text-danger">
                                            <i class="ti ti-asterisk-simple"></i>
                                            ราคา <span class="text-muted fw-normal d-block">(เช่น 46.72)</span>
                                        </label>
                                        <div class="of-ctl">
                                            <input type="text" name="PRICE" class="form-control text-end js-comma"
                                                inputmode="decimal" autocomplete="off" placeholder="0.00" required>
                                            {{-- ยืนราคาถึงวันที่ (26/10/2569) — zcustprice.enddate ของลูกค้า + สินค้านี้ · เติมใน loadSaleinfoLastOrder() --}}
                                            <div class="form-text">ยืนราคาถึง: <span id="saleinfo_valid_to" class="fw-semibold">—</span></div>
                                        </div>
                                    </div>

                                    {{-- สั่งซื้อล่าสุดของ "ลูกค้าคนนี้ + สินค้าชิ้นนี้" จากใบสั่งซื้อ (12/10/2569 ตามจอ Access เดิม)
                                         ดึงจาก saleinfo/last-order → morder + suborder · อ่านอย่างเดียว ไม่ได้บันทึก
                                         อยู่แถวเดียวกับ วันที่เริ่มซื้อ / ราคา ตามที่ผู้ใช้สั่ง (เดิมอยู่ใต้กล่องข้อมูลลูกค้า) --}}
                                    <div class="col-md-4">
                                        <div class="px-3 py-2 rounded" style="background-color: #b5dfe0; border: 1px solid #9fd0d1;">
                                            <div class="small fw-semibold mb-1">สั่งซื้อล่าสุด (เฉพาะเบอร์นี้)</div>
                                            <div class="row gx-2 gy-1">
                                                <div class="col-6 small">Lot ล่าสุด</div>
                                                <div class="col-6 small fw-semibold" id="saleinfo_last_lot">—</div>
                                                <div class="col-6 small">วันที่ส่งมอบล่าสุด</div>
                                                <div class="col-6 small fw-semibold" id="saleinfo_last_dv">—</div>
                                                {{-- เต็มความกว้างกล่อง — ข้อความ "ไม่พบประวัติการสั่งซื้อ (ข้อมูลตั้งแต่ …)" ยาว (04/12/2569) --}}
                                                <div class="col-12 small fw-semibold text-danger" id="saleinfo_last_note"></div>
                                            </div>
                                        </div>
                                    </div>
                                    {{-- ปิดไว้ก่อน: NoAcp เป็นคอลัมน์ใน uprice ของเดิม (มีค่า 1 อยู่ 114 จาก 60,603 แถว)
                                         แต่ "ไม่รับ Order เบอร์นี้" เป็นการเดาความหมายจากชื่อคอลัมน์ — ไม่มีช่องนี้ในจอเก่า
                                         รอลูกค้ายืนยันความหมายก่อนค่อยเปิดใช้ (คอลัมน์ NoAcp ใน uprice ยังอยู่ ค่าเดิมไม่ถูกแตะ)
                                    <div class="col-md-6">
                                        <div class="form-check p-2 rounded border border-danger-subtle bg-danger-subtle ms-2">
                                            <input class="form-check-input" type="checkbox" name="NoAcp" value="1" id="saleinfo_noacp">
                                            <label for="saleinfo_noacp" class="form-check-label text-danger fw-semibold ms-1">
                                                ไม่รับ Order เบอร์นี้ (NoAcp)
                                            </label>
                                        </div>
                                    </div>
                                    --}}

                                    {{-- หมายเหตุ 2 ช่อง = REM1 / REM2 ของ `uprice` (07/09/2569)
                                         REM2 เคยปิดไว้ (คิดว่าเลิกใช้เพราะมีตารางประวัติแทน) — ผู้ใช้สั่งให้เปิดคืน
                                         ทั้งคู่ varchar(255) (ขยายจาก 100 — 22/12/2569) และเป็นคู่เดียวกับที่ฟอร์มอนุมัติใบสั่งซื้อโชว์เป็น REM1 / REM2 --}}
                                    {{-- 06/10/2569: ตัวอย่างในวงเล็บยาวเกินความกว้าง label → ย้ายลงไปเป็น form-text ใต้ช่อง --}}
                                    <div class="col-12 of-row">
                                        <label class="form-label">
                                            <i class="ti ti-note me-1"></i>
                                            หมายเหตุ
                                        </label>
                                        {{-- 19/10/2569: รวม label เหลืออันเดียว — 2 ช่องกรอก (REM1 / REM2) อยู่ใน .of-ctl เดียวกัน --}}
                                        <div class="of-ctl">
                                            <input type="text" name="REM1" maxlength="255" class="form-control">
                                            <input type="text" name="REM2" maxlength="255" class="form-control mt-2">
                                            {{-- 19/10/2569: ตัวอย่าง 2 ช่องรวมเป็นบรรทัดเดียวต่อกันใต้ช่องที่ 2 --}}
                                            <div class="form-text"><span class="text-muted fw-normal">(เช่น เฉพาะเบอร์คิดราคาพิเศษ เช็คราคาก่อนเปิด ORDER) (เช่น เดิม 46.72.- ปรับลด 08/12/25 @44.62.-)</span></div>
                                        </div>
                                    </div>
                                    {{-- STD Revise = uprice.STDrev varchar(255) (19/10/2569 · ขยายจาก 50 — 22/12/2569) --}}
                                    <div class="col-12 of-row">
                                        <label class="form-label">
                                            <i class="ti ti-file-check me-1"></i>
                                            STD Revise
                                        </label>
                                        <div class="of-ctl">
                                            <input type="text" name="STDrev" maxlength="255" class="form-control">
                                            <div class="form-text"><span class="text-muted fw-normal">(เช่น 16/10/26 MB RED L-691015/92 HDPE R1760=2 PHR)</span></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- ─── กลุ่ม: บรรจุภัณฑ์ และผู้อนุมัติ ─── --}}
                            <div class="mb-3">
                                <div class="d-flex align-items-center mb-3 ps-2"
                                    style="border-left: 3px solid #E08A1E;">
                                    <i class="ti ti-package me-2" style="color: #b26a09;"></i>
                                    <span class="fw-semibold" style="font-size: 0.95rem; color: #b26a09;">
                                        บรรจุภัณฑ์ และผู้อนุมัติ
                                    </span>
                                </div>

                                <div class="row gx-3 gy-2" style="--of-lw: 130px;">
                                    <div class="col-md-6 of-row">
                                        <label class="form-label">ระบุข้างบรรจุภัณฑ์</label>
                                        <div class="of-ctl">
                                            <input type="text" name="PackRem" maxlength="85" class="form-control">
                                            {{-- ตัวอย่างยาวเกินความกว้าง label → อยู่ใต้ช่องแทน (06/10/2569) --}}
                                            <div class="form-text"><span class="text-muted fw-normal">(เช่น PP AZ 864 (NH-361L))</span></div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 of-row">
                                        <label class="form-label">Label DB <span class="text-muted fw-normal d-block">(ข้อความบนฉลาก)</span></label>
                                        <div class="of-ctl">
                                            <input type="text" name="Label" maxlength="85" class="form-control">
                                        </div>
                                    </div>
                                    {{-- ในบิล = uprice.inBill varchar(85) — ช่องยาวเต็มแถว (19/10/2569) --}}
                                    <div class="col-12 of-row">
                                        <label class="form-label">ในบิล</label>
                                        <div class="of-ctl">
                                            <input type="text" name="inBill" maxlength="85" class="form-control">
                                        </div>
                                    </div>
                                    <div class="col-md-6 of-row">
                                        <label class="form-label">ผู้บริหาร (ผู้อนุมัติราคา)</label>
                                        <div class="of-ctl">
                                            <input type="text" name="Author" maxlength="50" class="form-control">
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    {{-- ─── ประวัติการปรับราคา — แสดงเมื่อรหัสลูกค้า + รหัสสินค้า ตรงกับที่เคยบันทึกไว้ ─── --}}
                    {{-- โหลดผ่าน AJAX (saleinfo/history) เมื่อกรอกครบ — ดู index.blade.php --}}
                    <div id="saleinfo_history_card" class="card shadow-sm mb-3 d-none saleinfo-history">
                        <div class="card-header py-2 px-3 d-flex align-items-center justify-content-between">
                            <h6 class="mb-0 fw-semibold d-flex align-items-center" style="color: #7a4d05;">
                                <i class="ti ti-history me-1"></i>
                                ประวัติการปรับราคา
                            </h6>
                            <span class="badge rounded-pill" id="saleinfo_history_count"
                                style="background-color: #E08A1E; color: #fff;">0 รายการ</span>
                        </div>

                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            {{-- ถอดคอลัมน์ "วันที่แจ้งปรับ" / "MOQ (kg)" ออกคู่กับช่องในฟอร์ม (07/09/2569) --}}
                                            <th class="text-center">วันที่เริ่มซื้อ</th>
                                            <th>รหัสสินค้า</th>
                                            <th class="text-end">ราคา</th>
                                            <th>หมายเหตุ</th>
                                        </tr>
                                    </thead>
                                    <tbody id="saleinfo_history_body">
                                        {{-- เติมด้วย JS --}}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    {{-- ─── ราคาตามขนาดบรรจุ (DB) — คำนวณชุดเดียวกับจอ "ค้นหาราคาสินค้า" (25/08/2569) ─── --}}
                    {{-- ดึงจาก saleinfo/price-lookup → ProductPriceService::lookup(รหัสสินค้า)          --}}
                    {{-- ราคา 1 = ราคาทุน × คูณ ÷ หาร + บวก · ราคา 2/3 และ DB คูณต่อกันเป็นขั้น ๆ       --}}
                    {{-- ⚠ ค่าสีทั้งสิ้น / % สี ยังไม่รู้สูตร — คง wip ไว้เฉพาะกล่องนั้น                --}}
                    <div class="card shadow-sm mb-0 saleinfo-dbprice">
                        <div class="card-header py-2 px-3 d-flex align-items-center justify-content-between">
                            <h6 class="mb-0 fw-semibold d-flex align-items-center" style="color: #7a4d05;">
                                <i class="ti ti-calculator me-1"></i>
                                คำนวนราคา
                            </h6>
                            <span class="small text-muted">คำนวณจากรหัสสินค้า</span>
                        </div>

                        <div class="card-body p-4">
                            {{-- ทั้ง section เป็น grid เดียว: ราคา 3 ช่อง/แถว + กล่องค่าสี span 2 แถวทางขวา --}}
                            <div class="dbprice-layout">
                                <div class="dbprice-tier">
                                    <div class="dbprice-tier-label">ราคา 1</div>
                                    <div class="dbprice-value">
                                        <span class="dbprice-unit">฿</span>
                                        <input type="text" name="db_price_1" class="dbprice-input" placeholder="—" readonly tabindex="-1">
                                    </div>
                                </div>
                                <div class="dbprice-tier">
                                    <div class="dbprice-tier-label">ราคา 2</div>
                                    <div class="dbprice-value">
                                        <span class="dbprice-unit">฿</span>
                                        <input type="text" name="db_price_2" class="dbprice-input" placeholder="—" readonly tabindex="-1">
                                    </div>
                                </div>
                                <div class="dbprice-tier">
                                    <div class="dbprice-tier-label">ราคา 3</div>
                                    <div class="dbprice-value">
                                        <span class="dbprice-unit">฿</span>
                                        <input type="text" name="db_price_3" class="dbprice-input" placeholder="—" readonly tabindex="-1">
                                    </div>
                                </div>
                                <div class="dbprice-tier">
                                    <div class="dbprice-tier-label">DB 3 - 4 Kg.</div>
                                    <div class="dbprice-value">
                                        <span class="dbprice-unit">฿</span>
                                        <input type="text" name="db_price_3_4" class="dbprice-input" placeholder="—" readonly tabindex="-1">
                                    </div>
                                </div>
                                <div class="dbprice-tier">
                                    <div class="dbprice-tier-label">DB 1 - 2 Kg.</div>
                                    <div class="dbprice-value">
                                        <span class="dbprice-unit">฿</span>
                                        <input type="text" name="db_price_1_2" class="dbprice-input" placeholder="—" readonly tabindex="-1">
                                    </div>
                                </div>

                                {{-- กล่องค่าสี — วางขวา span 2 แถว (คุมด้วย CSS .dbprice-colorbox)
                                     ยังเป็น wip: ยังไม่รู้สูตร/ที่มาของ "ค่าสีทั้งสิ้น" กับ "% สี" --}}
                                <div class="dbprice-colorbox wip">
                                    <div class="dbprice-colorcell">
                                        <div class="dbprice-colorlabel">ค่าสีทั้งสิ้น</div>
                                        <div class="dbprice-colorval text-danger" id="saleinfo_color_cost">—</div>
                                    </div>
                                    <div class="dbprice-colorcell">
                                        <div class="dbprice-colorlabel">% สี</div>
                                        <div class="dbprice-colorval" id="saleinfo_color_pct">—</div>
                                    </div>
                                </div>
                            </div>

                            {{-- ราคากลุ่ม A/B/C ของรหัสสินค้านี้ — `zcolorrate.rate_A/B/C` (06/10/2569)
                                 มากับ saleinfo/price-lookup (key `color_rate`) · รหัสที่ไม่มีในกลุ่มราคา = ขีด "—"
                                 ป้ายเกณฑ์มาจาก PriceApprovalController::priceGroups() ไม่ hard-code ซ้ำ --}}
                            <div class="dbprice-grouphead mt-3 mb-2">
                                <i class="ti ti-stack-2 me-1"></i>
                                ราคากลุ่ม
                                <span class="dbprice-groupnone d-none" id="saleinfo_group_none">รหัสสินค้านี้ไม่มีในกลุ่มราคา</span>
                            </div>
                            <div class="dbprice-groups">
                                @foreach (\App\Http\Controllers\PriceApprovalController::priceGroups() as $g)
                                    <div class="dbprice-tier">
                                        <div class="dbprice-tier-label">{{ $g['label'] }}</div>
                                        <div class="dbprice-value">
                                            <span class="dbprice-unit">฿</span>
                                            <input type="text" id="saleinfo_group_{{ $g['group'] }}" class="dbprice-input" placeholder="—" readonly tabindex="-1">
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            {{-- ที่มาของราคา: ราคาทุน · เงื่อนไขที่จับคู่ได้ · สูตรคูณ/หาร/บวก
                                 คำนวณไม่ได้ก็บอกเหตุผลตรงนี้ ไม่ปล่อยช่องว่างเงียบ ๆ --}}
                            <div class="saleinfo-price-note mt-3" id="saleinfo_price_note"></div>
                        </div>
                    </div>

                </div>

                <!-- Footer -->
                <div class="modal-footer justify-content-between flex-wrap gap-2">
                    <div class="d-flex gap-2 flex-wrap">
                        {{-- ลบ — แสดงเฉพาะโหมดแก้ไข (JS ถอด d-none ให้) --}}
                        <button type="button" id="btn_delete_saleinfo" class="btn btn-label-danger d-none">
                            <i class="ti ti-trash me-1"></i>
                            ลบราคานี้
                        </button>
                        {{-- โหมดแก้ไขของผู้ที่ไม่ใช่ MK Admin (02/11/2569) — JS ถอด d-none ให้ --}}
                        <span id="saleinfo_readonly_note" class="badge bg-label-warning align-self-center d-none">
                            <i class="ti ti-lock me-1"></i>ดูได้อย่างเดียว — แก้ไขราคาได้เฉพาะ MK Admin
                        </span>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">
                            ปิด
                        </button>
                        <button type="submit" id="btn_save_saleinfo" class="btn btn-success px-5">
                            <i class="ti ti-device-floppy me-1"></i>
                            บันทึกราคา
                        </button>
                    </div>
                </div>

            </form>

        </div>
    </div>
</div>
