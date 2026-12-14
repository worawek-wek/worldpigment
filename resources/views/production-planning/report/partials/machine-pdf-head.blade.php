{{-- หัวคอลัมน์ของรายงานเครื่องจักร (PDF) — ใช้ซ้ำทุกบล็อกเครื่องจักร (14/12/2569) · ต้องส่ง $showProd --}}
    <thead>
        <tr>
            {{-- ความกว้างแยก 2 โปรไฟล์ (2026-09-12):
                 CP (แนวนอน) = มิลลิเมตรตายตัว รวมคอลัมน์อื่น ~254mm + Remark ยืดหยุ่นรับที่เหลือ → เต็มหน้า A4-L (~285mm)
                 แผนกอื่น (แนวตั้ง) = % รวมคอลัมน์อื่น 88% + Remark ยืดหยุ่น 12% → เต็มหน้า A4 --}}
            <th style="width: {{ $showProd ? '7mm' : '3%' }};">#</th>
            <th class="col-inplan" style="width: {{ $showProd ? '18mm' : '9%' }};">วันที่ลงแผน</th>
            <th style="width: {{ $showProd ? '18mm' : '9%' }};">Revise</th>
            <th style="width: {{ $showProd ? '28mm' : '16%' }};">Cust Name</th>
            <th style="width: {{ $showProd ? '18mm' : '9%' }};">เลขที่ใบเบิก</th>
            <th style="width: {{ $showProd ? '24mm' : '12%' }};">PRODUCT NO</th>
            <th style="width: {{ $showProd ? '16mm' : '8%' }};">LOT</th>
            <th style="width: {{ $showProd ? '18mm' : '9%' }};">น้ำหนักออเดอร์</th>
            <th style="width: {{ $showProd ? '12mm' : '7%' }};">TP</th>
            @if($showProd)
            <th style="width: 16mm;">Resin</th>
            <th style="width: 11mm;">Temp</th>
            <th style="width: 14mm;">CODE</th>
            <th style="width: 14mm;">Packaging</th>
            <th style="width: 11mm;">Batch</th>
            <th style="width: 16mm;">สุ่มตัวอย่าง</th>
            @endif
            {{-- รอบการผลิต ย้ายมาไว้ก่อน Remark (2026-09-14) --}}
            <th style="width: {{ $showProd ? '13mm' : '6%' }};">รอบการผลิต</th>
            {{-- Remark = คอลัมน์ยืดหยุ่น (ไม่กำหนดความกว้าง) รับพื้นที่ที่เหลือของตาราง
                 — กันคอลัมน์สุดท้ายหายเมื่อผลรวมความกว้างคอลัมน์อื่นชนขอบตาราง (2026-09-12) --}}
            <th>Remark</th>
        </tr>
    </thead>
