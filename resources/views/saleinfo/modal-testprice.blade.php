{{-- ═══════════════════════════════════════════════════════════════════ --}}
{{-- Modal: Test Price (จอเก่าชื่อ "TEST PRICE 27.03.2013")                --}}
{{-- Trigger: data-bs-target="#testPriceModal"                            --}}
{{-- กรอกได้แค่ Customer / Test No. / Lot Test — ที่เหลืออ่านอย่างเดียว     --}}
{{-- ต่อข้อมูลแล้ว 25/08/2569 → GET saleinfo/test-price                     --}}
{{--   ใบเทส = access_testmai (TestNo / Lotno / TDecs / CResin / Resin / TNet) --}}
{{--   "ตั้งเบอร์เป็น" = access_compo.PdCode ของ TestNo นั้น                 --}}
{{--   ชื่อลูกค้า = customer.name (CName ในไฟล์ Access เป็น "?" ถาวร)        --}}
{{--   ราคา 1/2/3 + DB = ProductPriceService::quote(เบอร์ที่ตั้ง, TNet)      --}}
{{--   Price Quotation = access_quote.Remark ของ TestNo นั้น (19/10/2569)   --}}
{{-- 06/10/2569: ช่องกรอก/ช่องข้อมูลเทส เปลี่ยนเป็น label อยู่ซ้าย            --}}
{{--   (โครง .of-form / .of-row / .of-ctl — CSS กลางใน layout/inc_header)    --}}
{{--   กล่อง Price 1/2/3 + DB คงผังเดิม (label บน — กล่องราคาเล็กเรียงแนวนอน)  --}}
{{-- ═══════════════════════════════════════════════════════════════════ --}}
<div class="modal modalHeadDecor fade" id="testPriceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <!-- Header -->
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="ti ti-flask me-1"></i>
                    Test Price
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            {{-- ไม่มี <form> — ฟอร์มนี้ไม่มีการบันทึก กัน Enter เผลอ submit --}}
            <div class="modal-body px-4 py-4 of-form" style="background-color: #f8f9fb; --of-lw: 120px;">

                {{-- ─── กลุ่ม: ลูกค้า / เลขที่เทส (ช่องที่กรอกได้) ─── --}}
                <div class="card shadow-sm mb-3" style="border: 1px solid #e3e5ea;">
                    <div class="card-body p-3">

                        {{-- 06/10/2569: label อยู่ซ้าย — ตัวอย่างในวงเล็บลงบรรทัดที่ 2 ของ label (d-block) --}}
                        <div class="row gx-3 gy-2">
                            <div class="col-md-4 of-row">
                                <label for="tp_customer" class="form-label fw-semibold">
                                    Customer <span class="text-muted fw-normal d-block">(เช่น 41008)</span>
                                </label>
                                <div class="of-ctl">
                                    <input type="text" id="tp_customer" class="form-control" autocomplete="off">
                                </div>
                            </div>
                            <div class="col-md-5 of-row of-row-auto">
                                <label class="form-label text-muted">ชื่อลูกค้า</label>
                                <div class="of-ctl">
                                    <div id="tp_cust_name" class="form-control-plaintext fw-medium ps-2 text-truncate">—</div>
                                </div>
                            </div>
                            <div class="col-md-3 text-md-end">
                                <button type="button" class="btn btn-success w-100" id="tp_refresh">
                                    <i class="ti ti-refresh me-1"></i>
                                    Refresh
                                </button>
                            </div>

                            {{-- Test No. / Lot Test ขยายจาก col-md-3 เป็น col-md-6 (label กินที่ด้านซ้าย)
                                 "ตั้งเบอร์เป็น" จึงลงไปอยู่แถวของตัวเอง (col-12) --}}
                            <div class="col-md-6 of-row">
                                <label for="tp_testno" class="form-label fw-semibold">
                                    Test No. <span class="text-muted fw-normal d-block">(เช่น 25/0077/4)</span>
                                </label>
                                <div class="of-ctl">
                                    <input type="text" id="tp_testno" class="form-control" autocomplete="off">
                                    {{-- ไม่พบ Test No. แบบตรงตัว = แจ้งเตือนตรงนี้ ไม่ค้นแบบใกล้เคียง (07/12/2569) --}}
                                    <div class="form-text text-danger d-none" id="tp_testno_msg"></div>
                                </div>
                            </div>
                            <div class="col-md-6 of-row">
                                <label for="tp_lottest" class="form-label fw-semibold">
                                    Lot Test <span class="text-muted fw-normal d-block">(เช่น 680717-2/77)</span>
                                </label>
                                <div class="of-ctl">
                                    <input type="text" id="tp_lottest" class="form-control" autocomplete="off">
                                    {{-- ไม่พบ Lot แบบตรงตัว = แจ้งเตือนตรงนี้ ไม่ค้นแบบใกล้เคียง (07/12/2569) --}}
                                    <div class="form-text text-danger d-none" id="tp_lottest_msg"></div>
                                </div>
                            </div>
                            <div class="col-12 of-row">
                                <label class="form-label text-danger">ตั้งเบอร์เป็น</label>
                                <div class="of-ctl">
                                    <div id="tp_setcode" class="form-control fw-semibold text-truncate"
                                        style="background-color: #f6b98a; border-color: #e08a1e;">—</div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- ─── ตัวเดินระเบียน (24/12/2569) — ใบเทสทุกใบที่เข้าเงื่อนไข เรียงวันที่เทสล่าสุดก่อน ─── --}}
                {{-- ผังเดียวกับแถบ "ระเบียน" ของฟอร์มอนุมัติใบสั่งซื้อ · JS: tpGo() / tpStep() / tpRenderNav() --}}
                <div class="tp-nav mb-3" id="tp_nav">
                    <span class="fw-semibold me-2">ระเบียน:</span>
                    <button type="button" class="btn btn-sm btn-label-secondary" id="tp_nav_first" onclick="tpGo(1)" title="ล่าสุด" disabled>
                        <i class="ti ti-chevrons-left"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-label-secondary" id="tp_nav_prev" onclick="tpStep(-1)" title="ก่อนหน้า" disabled>
                        <i class="ti ti-chevron-left"></i>
                    </button>
                    <input type="number" id="tp_pos" class="form-control form-control-sm text-center" style="width:80px;"
                        min="1" onchange="tpGo(this.value)" aria-label="ลำดับใบเทส" disabled>
                    <button type="button" class="btn btn-sm btn-label-secondary" id="tp_nav_next" onclick="tpStep(1)" title="ถัดไป" disabled>
                        <i class="ti ti-chevron-right"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-label-secondary" id="tp_nav_last" onclick="tpGo(tpTotal)" title="เก่าสุด" disabled>
                        <i class="ti ti-chevrons-right"></i>
                    </button>
                    <span class="ms-2">จาก <span id="tp_total" class="fw-bold">0</span></span>
                </div>

                {{-- ─── กลุ่ม: ผลที่ค้นได้ (อ่านอย่างเดียว) ─── --}}
                <div class="card shadow-sm mb-3" style="border: 1px solid #e3e5ea;">
                    <div class="card-header py-2 px-3 d-flex align-items-center justify-content-between"
                        style="background-color: #f4f5f7; border-bottom: 2px solid #b6b9c2; border-radius: 0.375rem 0.375rem 0 0;">
                        <h6 class="mb-0 fw-semibold text-body">
                            <i class="ti ti-file-description me-1"></i>
                            ข้อมูลเทส
                        </h6>
                        {{-- ใบที่ค้นเจอ: Test No. + วันที่เทส (เติมด้วย JS) --}}
                        <span class="small text-muted" id="tp_meta"></span>
                    </div>

                    <div class="card-body p-3">
                        <div class="mb-2 of-row">
                            <label class="form-label">Sample</label>
                            <div class="of-ctl">
                                <input type="text" id="tp_sample" class="form-control" readonly tabindex="-1">
                            </div>
                        </div>
                        <div class="mb-2 of-row">
                            <label class="form-label">Resin ที่ลูกค้าใช้</label>
                            <div class="of-ctl">
                                <input type="text" id="tp_resin_cust" class="form-control" readonly tabindex="-1">
                            </div>
                        </div>
                        <div class="mb-0 of-row">
                            <label class="form-label">Resin (Match)</label>
                            <div class="of-ctl">
                                <input type="text" id="tp_resin_match" class="form-control" readonly tabindex="-1">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Price Quotation + SEARCH ─── --}}
                {{-- 19/10/2569: ช่องนี้ = access_quote.Remark ของ TestNo (ตาราง Quote จาก Quote.mdb) — ถอด wip แล้ว --}}
                <div class="card shadow-sm mb-3" style="border: 1px solid #cfe3c4;">
                    <div class="card-header py-2 px-3"
                        style="background-color: #8fd18f; border-bottom: 2px solid #5aa85a; border-radius: 0.375rem 0.375rem 0 0;">
                        <h6 class="mb-0 fw-semibold" style="color: #1e4d1e;">
                            <i class="ti ti-file-invoice me-1"></i>
                            Price Quotation
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-9">
                                <input type="text" id="tp_quotation" class="form-control" readonly tabindex="-1">
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-label-secondary w-100" id="tp_search">
                                    <i class="ti ti-search me-1"></i>
                                    SEARCH
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Price 1/2/3 + DB tier ─── --}}
                {{-- คิดจากต้นทุนสูตรของใบเทส (TNet) ด้วยเครื่องคิดราคาตัวเดียวกับทั้งระบบ --}}
                <div class="card shadow-sm mb-3" style="border: 1px solid #e3d3c4;">
                    <div class="card-body p-3" style="background-color: #f6e6dc;">

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label small mb-1 fw-semibold">Price 1</label>
                                <input type="text" id="tp_price_1" class="form-control text-end fw-semibold"
                                    readonly tabindex="-1">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1 fw-semibold">Price 2</label>
                                <input type="text" id="tp_price_2" class="form-control text-end fw-semibold"
                                    readonly tabindex="-1">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small mb-1 fw-semibold">Price 3</label>
                                <input type="text" id="tp_price_3" class="form-control text-end fw-semibold"
                                    readonly tabindex="-1">
                                {{-- ป้าย DB ตัวแรกเกาะอยู่กับ Price 3 (ตามจอเก่า) --}}
                                <span class="badge w-100 mt-1 py-1"
                                    style="background-color: #ffff9e; color: #4d4d00;">DB 5 Kg.up</span>
                            </div>
                        </div>

                        <div class="row g-3 mt-0">
                            <div class="col-md-4 offset-md-4">
                                <input type="text" id="tp_db_3_4" class="form-control text-end fw-semibold"
                                    readonly tabindex="-1" style="background-color: #d9dade;">
                                <span class="badge bg-label-success w-100 mt-1 py-1">DB 3 - 4 Kg.</span>
                            </div>
                            <div class="col-md-4">
                                <input type="text" id="tp_db_1_2" class="form-control text-end fw-semibold"
                                    readonly tabindex="-1" style="background-color: #d9dade;">
                                <span class="badge bg-label-success w-100 mt-1 py-1">DB 1 - 2 Kg.</span>
                            </div>
                        </div>

                        {{-- ที่มาของราคา: ต้นทุนสูตร · เงื่อนไขที่เข้า · สูตรคูณ/หาร/บวก
                             คิดราคาไม่ได้ก็บอกเหตุผลตรงนี้ ไม่ปล่อยช่องว่างเงียบ ๆ --}}
                        <div class="saleinfo-price-note mt-3" id="tp_price_note"></div>

                    </div>
                </div>

                {{-- ─── โน้ตจากจอเก่า (คัดตามตัวอักษร ยังไม่ได้เอาไปคำนวณ) ─── --}}
                <div class="p-3 rounded" style="background-color: #fdf3e3; border: 1px solid #f0dfc0;">
                    <div class="small fw-semibold text-danger mb-0">
                        <i class="ti ti-info-circle me-1"></i>
                        Test No. ที่มี /HML หมายถึง เทสปรับสารโลหะหนักออก
                    </div>
                </div>

            </div>

            <!-- Footer -->
            <div class="modal-footer">
                <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">
                    ปิด
                </button>
            </div>

        </div>
    </div>
</div>
