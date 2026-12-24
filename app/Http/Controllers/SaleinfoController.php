<?php

namespace App\Http\Controllers;

use App\Models\Emp;
use App\Models\Saleinfo;
use App\Services\AccessControl;
use App\Services\ProductPriceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * กำหนดราคา (ราคาสินค้าต่อลูกค้า)
 *
 * ⚠ เขียนลงตาราง legacy `uprice` โดยตรง (29/08/2569 ตามที่ผู้ใช้ยืนยัน)
 * เดิมเขียนลง `tb_saleinfo` ที่สร้างใหม่ ทำให้ราคาอยู่ 2 ที่ไม่ตรงกัน และหน้าอื่น
 * ที่อ่าน `uprice` อยู่ (เติมชื่อสินค้า/หมายเหตุในใบสั่งซื้อ · กล่องราคาในฟอร์ม
 * อนุมัติใบสั่งซื้อ · กล่อง "ราคาที่ตกลงไว้ล่าสุด" ในใบขออนุมัติราคาพิเศษ)
 * มองไม่เห็นราคาที่ตั้งจากเมนูนี้ ⇒ ตอนนี้ตั้งราคาที่นี่แล้วมีผลกับหน้าเหล่านั้นทันที
 *
 * แถบข้อมูลลูกค้าดึงจากตาราง `customer` ผ่าน CustNo → code
 *
 * ช่อง "วันที่แจ้งปรับ" (`NotifyDate`) และ "MOQ (kg)" **ถอดออกจากฟอร์มแล้ว** (07/09/2569)
 * ตามที่ผู้ใช้สั่ง — `uprice` ไม่มีคอลัมน์รองรับ ทั้งคู่จึงไม่เคยถูกบันทึกอยู่แล้ว
 * (ถอดออกทั้งช่องกรอกและคอลัมน์ในตาราง "ประวัติการปรับราคา")
 * ⚠ ช่อง `DATE` เปลี่ยนป้ายบนฟอร์มเป็น **"วันที่เริ่มซื้อ"** — คอลัมน์ใน DB ยังชื่อเดิม
 *
 * ยังไม่ทำ: ค่าสี/%สี — รอสรุปสูตรกับลูกค้า
 */
class SaleinfoController extends Controller
{
    /** คอลัมน์ที่รับจากฟอร์มได้ */
    private const COLUMNS = [
        'CustNo', 'st_code', 'ITEMNO', 'DATE', 'PRICE',
        'REM1', 'REM2', 'PackRem', 'Label', 'Author',   // REM2 = ช่อง "หมายเหตุ 2" (เปิดคืน 07/09/2569)
        'STDrev', 'inBill',   // ช่อง "STD Revise" / "ในบิล" (19/10/2569)
        // 'NotifyDate', 'MOQ',   // ถอดออกจากฟอร์มแล้ว 07/09/2569 — `uprice` ไม่มี 2 คอลัมน์นี้
        // 'NoAcp',   // ปิดไว้ก่อน — รอลูกค้ายืนยันความหมาย (ดู extractForm)
    ];

    public function index(Request $request)
    {
        $data['page_url'] = 'saleinfo';
        // ฟอร์มแก้ไข: รหัสลูกค้า / ชื่อสินค้า / รหัสสินค้า แก้ได้เฉพาะแผนก IT (26/10/2569)
        $data['can_edit_keys'] = self::canEditKeyFields();
        // แก้ไขราคาที่บันทึกแล้วได้เฉพาะ MK Admin (02/11/2569) — เกณฑ์เดียวกับฐานข้อมูลลูกค้า
        // เพิ่ม/แก้ไขราคาได้เฉพาะพนักงานแผนก MK ที่ role = "MK Admin" (08/12/2569 ตามที่ผู้ใช้สั่ง — เดิมใช้ role Admin)
        $data['can_edit_saved'] = CustomerController::canEditCustomerMain();

        return view('saleinfo.index', $data);
    }

    /**
     * GET — รายการราคา (uprice) + ชื่อ/เงื่อนไขลูกค้าจากตาราง customer
     */
    public function datatable(Request $request)
    {
        $results = Saleinfo::query()
            ->leftJoin('customer as c', 'uprice.CustNo', '=', 'c.code')
            ->select('uprice.*', 'c.name as custname', 'c.term as term')
            ->orderByDesc('uprice.id');

        $this->applyFilters($results, $request);

        $limit = @$request['limit'] ?: 15;

        $data['list_data'] = $results->paginate($limit);

        return view('saleinfo.table', $data);
    }

    /**
     * GET — ข้อมูลลูกค้าจากรหัส (ให้ฟอร์มเติมแถบข้อมูลลูกค้าอัตโนมัติ)
     */
    public function customerLookup($code)
    {
        $cust = DB::table('customer')
            ->where('code', $code)
            ->first(['code', 'name', 'nameEN', 'road', 'term']);

        if (!$cust) {
            return response()->json(['found' => false]);
        }

        return response()->json([
            'found' => true,
            'code'   => $cust->code,
            'name'   => $cust->name ?: $cust->nameEN,
            'road'   => $cust->road,
            'term'   => $cust->term,
        ]);
    }

    /**
     * ตารางสำเนาจากไฟล์ Access — ชื่อแท็บ → ชื่อตารางบน MySQL + คอลัมน์ที่ใช้ค้นหา
     *
     * (ดู migration create_access_mirror_tables — ข้อมูลถูกคัดลอกมาจาก formula_2000.mdb)
     */
    private const ACCESS_TABS = [
        'compo'   => ['table' => 'access_compo',   'search' => ['PdCode', 'PdCodes', 'TestNo', 'ChangeNo']],
        'pdprice' => ['table' => 'pdprice', 'search' => ['PdCode']],
        'testmai' => ['table' => 'access_testmai', 'search' => ['TestNo', 'Lotno', 'TDecs', 'CCode', 'CName', 'Resin', 'Matcher']],
    ];

    /**
     * GET — ข้อมูลดิบของตารางที่ยกมาจากไฟล์ Access (อ่านอย่างเดียว)
     *
     * ใช้ให้ลูกค้าตรวจว่าข้อมูลที่ย้ายขึ้น server มาครบ/ตรงกับไฟล์เดิมไหม
     * คืน HTML partial ให้ AJAX เอาไปแปะ (รูปแบบเดียวกับ datatable ของหน้านี้)
     */
    public function accessData(Request $request)
    {
        $tab = $request->query('tab', 'pdprice');
        if (!isset(self::ACCESS_TABS[$tab])) {
            $tab = 'pdprice';
        }

        $config = self::ACCESS_TABS[$tab];
        $query  = DB::table($config['table'])->orderBy('id');   // เรียงตาม id = ลำดับเดิมในไฟล์ Access

        $search = trim((string) $request->query('access_search'));
        if ($search !== '') {
            $query->where(function ($q) use ($config, $search) {
                foreach ($config['search'] as $col) {
                    $q->orWhere($col, 'LIKE', "%{$search}%");
                }
            });
        }

        $limit = (int) $request->query('access_limit', 15);
        $limit = in_array($limit, [15, 50, 100], true) ? $limit : 15;

        // ไม่ append query เดิมเข้า URL ของเลขหน้า — ฝั่ง JS ส่ง tab/คำค้น/limit มาให้ทุกครั้งอยู่แล้ว
        // ถ้า append ด้วยจะได้ query ซ้ำสองชุดใน URL
        // withPath: ผูก URL ของเลขหน้ากับ path ของ request นี้ตรง ๆ ไม่พึ่ง path resolver ส่วนกลาง
        $data['tab']       = $tab;
        $data['list_data'] = $query->paginate($limit)->withPath($request->url());

        return view('saleinfo.access-table', $data);
    }

    /**
     * GET — ค้นหาราคาสินค้า (modal "New Price")
     *
     * ราคาทุนมาจากตาราง `pdprice` (สำเนาของ PdPrice ในไฟล์ Access)
     * แล้วคิดราคาขายตามตารางเงื่อนไขของลูกค้าใน `config/product_price.php`
     *   ราคาขาย 1 = Price × คูณ ÷ หาร + บวก → ราคาขาย 2 = 1 × 1.14 → ราคาขาย 3 = 2 × 1.30
     */
    public function priceLookup(Request $request, ProductPriceService $prices)
    {
        $code = trim((string) $request->query('code'));

        try {
            $result = $prices->lookup($code);

            // ราคากลุ่ม A/B/C ของรหัสสินค้านี้ จาก `zcolorrate` (06/10/2569) — ไม่มีในตาราง = null
            // ไม่ขึ้นกับราคาทุน: รหัสที่คำนวณราคา 1/2/3 ไม่ได้ ก็ยังมีราคากลุ่มได้
            $result['color_rate'] = $code === '' ? null : DB::table('zcolorrate')
                ->where('colorno', $code)
                ->first(['rate_A', 'rate_B', 'rate_C']);

            return response()->json($result);
        } catch (\Throwable $e) {
            // อ่านตารางราคาทุนไม่ได้ (ยังไม่ได้ migrate / ยังไม่ได้ import ข้อมูล)
            // — บอกให้รู้ ไม่ใช่โชว์ราคา 0 ให้เข้าใจผิด
            return response()->json([
                'found'      => false,
                'code'       => $code,
                'base_price' => null,
                'rule'       => null,
                'prices'     => null,
                'color_rate' => null,
                'reason'     => 'อ่านข้อมูลราคาทุนไม่ได้: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET — Test Price (JSON) : ข้อมูลของใบเทส 1 ใบ + ราคาที่คำนวณได้ (25/08/2569)
     *
     * คีย์ค้น = Customer / Test No. / Lot Test (กรอกช่องไหนก็ได้ กรอกหลายช่อง = ต้องตรงทุกช่อง)
     * ค้นด้วย Customer อย่างเดียวได้ (24/12/2569) — เรียงวันที่เทสล่าสุดก่อน แล้วเดินดูทีละใบด้วย `pos` (เริ่มที่ 1)
     * ช่องที่ผู้ใช้ไม่ได้กรอก จอจะเติมให้เองจากใบที่ค้นเจอ
     *
     * จอนี้อ่านอย่างเดียว ไม่มีการบันทึก — ประกอบจาก 3 ตาราง:
     *   `access_testmai` (สำเนา TestMai ของไฟล์ Access)  = ตัวใบเทส (ลูกค้า / Lot / Sample / Resin / ต้นทุนสูตร)
     *   `access_compo`   (สำเนา Compo)                    = เบอร์ที่ตั้งให้สูตรนี้ (PdCode) → ช่อง "ตั้งเบอร์เป็น"
     *   `customer`                                        = ชื่อลูกค้าภาษาไทย (`access_testmai.CName` เป็น "?" ถาวร)
     *
     * ราคา 1/2/3 + DB ใช้เครื่องคิดราคาตัวเดียวกับทั้งระบบ (ProductPriceService)
     * โดย **ต้นทุน = `access_testmai.TNet`** (= ผลรวม CNet ของสูตรในใบนั้น ตรวจกับข้อมูลจริงแล้ว)
     * ส่วนรหัสที่ใช้เลือก "เงื่อนไข" คือ `access_testmai.SPdCode` (19/10/2569 — เดิมใช้เบอร์จาก access_compo)
     * จึงคิดราคาได้แม้ยังไม่ได้ตั้งเบอร์ / เบอร์ยังไม่มีใน `pdprice`
     */
    public function testPrice(Request $request, ProductPriceService $prices)
    {
        $custno  = trim((string) $request->query('customer'));
        $testno  = trim((string) $request->query('testno'));
        $lottest = trim((string) $request->query('lottest'));

        // ชื่อลูกค้าโชว์ได้ตั้งแต่ยังไม่ระบุใบเทส (ผู้ใช้กรอกรหัสลูกค้าก่อนเป็นปกติ)
        $customer = $custno === ''
            ? null
            : DB::table('customer')->select('code', 'name')->where('code', $custno)->first();

        if ($custno === '' && $testno === '' && $lottest === '') {
            return response()->json([
                'found'    => false,
                'customer' => $customer,
                'reason'   => 'ระบุ Customer, Test No. หรือ Lot Test เพื่อค้นข้อมูลใบเทส',
            ]);
        }

        // Customer / Test No. / Lot Test เป็น "คีย์ค้น" เท่าเทียมกัน — กรอกช่องไหนก็ได้
        // ค้นแบบตรงตัว (TRIM) เท่านั้น — ไม่พบ = แจ้งเตือน ไม่ค้นแบบใกล้เคียง (07/12/2569 ตามที่ผู้ใช้สั่ง · เดิมยอม LIKE)
        $build = function (bool $loose) use ($testno, $lottest, $custno) {
            $q = DB::table('access_testmai');

            if ($testno !== '') {
                $loose
                    ? $q->where('TestNo', 'LIKE', '%' . $testno . '%')
                    : $q->whereRaw('TRIM(TestNo) = ?', [$testno]);
            }
            if ($lottest !== '') {
                $loose
                    ? $q->where('Lotno', 'LIKE', '%' . $lottest . '%')
                    : $q->whereRaw('TRIM(Lotno) = ?', [$lottest]);
            }
            if ($custno !== '') {
                $q->whereRaw('TRIM(CCode) = ?', [$custno]);
            }

            return $q;
        };

        $query = $build(false);
        $loose = false;

        if (!(clone $query)->exists()) {
            // Test No. / Lot Test ต้องตรงตัวเท่านั้น ไม่ค้นแบบใกล้เคียง → แจ้งเตือนแทน (07/12/2569 ตามที่ผู้ใช้สั่ง)
            // บอกให้ชัดว่าช่องไหนไม่พบ — เช็คทีละช่องแบบไม่สนเงื่อนไขอื่น
            $testnoMissing = $testno !== '' && !DB::table('access_testmai')
                ->whereRaw('TRIM(TestNo) = ?', [$testno])->exists();
            $lotMissing = $lottest !== '' && !DB::table('access_testmai')
                ->whereRaw('TRIM(Lotno) = ?', [$lottest])->exists();

            $msgs = [];
            if ($testnoMissing) $msgs[] = 'ไม่พบ Test No. "' . $testno . '" — กรุณาพิมพ์ให้ครบและตรงตัว';
            if ($lotMissing)    $msgs[] = 'ไม่พบ Lot Test "' . $lottest . '" — กรุณาพิมพ์ให้ครบและตรงตัว';
            // ค้นด้วยลูกค้าอย่างเดียว (24/12/2569)
            if ($testno === '' && $lottest === '') {
                $msgs[] = $customer
                    ? 'ไม่พบใบเทสของลูกค้า "' . $custno . '"'
                    : 'ไม่พบรหัสลูกค้า "' . $custno . '"';
            }

            return response()->json([
                'found'             => false,
                'customer'          => $customer,
                'testno_not_found'  => $testnoMissing,
                'lot_not_found'     => $lotMissing,
                'testno_msg'        => $testnoMissing ? $msgs[0] : null,
                'lot_msg'           => $lotMissing ? end($msgs) : null,
                // แต่ละช่องมีอยู่จริง แต่ไม่เข้ากัน (หรือไม่ใช่ของลูกค้าที่กรอก)
                'reason'            => $msgs ? implode(' · ', $msgs) : 'ไม่พบใบเทสที่ตรงกับที่ค้น',
            ]);
        }

        // เข้าเงื่อนไขได้หลายใบ → เรียงวันที่เทสล่าสุดก่อน แล้วส่งใบลำดับที่ `pos` (แถบเดินระเบียนบนจอ — 24/12/2569)
        $matches = (clone $query)->count();
        $pos     = min(max((int) $request->query('pos', 1), 1), max($matches, 1));
        $row     = (clone $query)->orderByDesc('Tdate')->orderByDesc('id')->offset($pos - 1)->first();

        if (!$row) {
            return response()->json([
                'found'    => false,
                'customer' => $customer,
                'reason'   => 'ไม่พบใบเทสที่ตรงกับที่ค้น',
            ]);
        }

        // ชื่อลูกค้าของใบที่เจอ (กรณีผู้ใช้ไม่ได้กรอกรหัสลูกค้ามา)
        if (!$customer) {
            $customer = DB::table('customer')->select('code', 'name')
                ->whereRaw('TRIM(code) = ?', [trim((string) $row->CCode)])->first();
        }

        // "ตั้งเบอร์เป็น" = เบอร์ที่ผูกกับสูตรของใบเทสนี้ (1 ใบอาจตั้งได้หลายเบอร์ → คั่นด้วย ", ")
        $codes = DB::table('access_compo')
            ->whereRaw('TRIM(TestNo) = ?', [trim((string) $row->TestNo)])
            ->distinct()->orderBy('PdCode')->pluck('PdCode')
            ->map(fn ($c) => trim((string) $c))->filter()->values();

        $setcode = $codes->implode(', ');
        $base    = (float) $row->TNet;

        // รหัสที่ใช้เลือกเงื่อนไขราคา = `access_testmai.SPdCode` (ตัวขึ้นต้นของเบอร์ เช่น 21 / 34)
        // แทนเบอร์จาก access_compo (19/10/2569 ตามที่ผู้ใช้สั่ง) — ช่อง "ตั้งเบอร์เป็น" ยังโชว์จาก compo เหมือนเดิม
        $spdcode = trim((string) ($row->SPdCode ?? ''));

        if ($spdcode === '') {
            $calc = [
                'found' => false, 'code' => null, 'base_price' => round($base, 2),
                'rule'  => null,  'prices' => null,
                'reason' => 'ใบเทสนี้ไม่มี SPdCode — เลือกเงื่อนไขราคาไม่ได้',
            ];
        } else {
            // SPdCode → แถวเงื่อนไข ตามตาราง config('product_price.spdcode_rules') (19/10/2569)
            $calc = $prices->quoteBySpdCode($spdcode, $base);
        }

        return response()->json([
            'found'    => true,
            'matches'  => $matches,
            'pos'      => $pos,     // ใบที่กำลังแสดง เริ่มที่ 1 (1 = วันที่เทสล่าสุด)
            'loose'    => $loose,   // true = ไม่เจอ Lot แบบตรงตัว เลยค้นแบบใกล้เคียงให้
            'customer' => $customer ?: ['code' => $row->CCode, 'name' => $row->CName],
            'setcode'  => $setcode,
            // Price Quotation = access_quote.Remark ของ TestNo นั้น (สำเนาตาราง Quote จาก Quote.mdb — 19/10/2569)
            'quote'    => DB::table('access_quote')
                ->whereRaw('TRIM(TestNo) = ?', [trim((string) $row->TestNo)])
                ->value('Remark'),
            'test'     => [
                'testno'      => trim((string) $row->TestNo),
                'testdate'    => $row->Tdate ? Carbon::parse($row->Tdate)->format('d/m/Y') : '',
                'lotno'       => trim((string) $row->Lotno),
                'sample'      => $row->TDecs,      // รายละเอียดตัวอย่างที่เทส
                'cust_resin'  => $row->CResin,     // Resin ที่ลูกค้าใช้
                'resin_match' => $row->Resin,      // Resin ที่ใช้ตอน match
                'tnet'        => round($base, 2),  // ต้นทุนสูตร (= ผลรวม CNet ของ access_compo)
                'matcher'     => $row->Matcher,
            ],
            'calc'     => $calc,
            'reason'   => null,
        ]);
    }
    /**
     * GET — อ่านราคา 1 รายการ (JSON) สำหรับเติมฟอร์มโหมดแก้ไข
     */
    public function edit($id)
    {
        $row = Saleinfo::find($id);
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        // ฟอร์มใช้ flatpickr d/m/Y → แปลงให้ตรงรูปแบบก่อนส่งกลับ
        $data = $row->toArray();
        $data['DATE'] = $row->DATE ? Carbon::parse($row->DATE)->format('d/m/Y') : '';

        // NotifyDate / MOQ ถอดออกจากฟอร์มแล้ว (07/09/2569) จึงไม่ต้องส่งค่าว่างไปให้อีก

        return response()->json(['found' => true, 'data' => $data]);
    }

    /**
     * GET — ประวัติการปรับราคาของคู่ลูกค้า/สินค้า (JSON)
     *
     * ใช้เติมตาราง "ประวัติการปรับราคา" ในฟอร์ม เมื่อกรอกรหัสลูกค้า + รหัสสินค้า
     * ตรงกับที่เคยบันทึกไว้ — เรียงจากปรับล่าสุดไปเก่าสุด
     */
    public function history(Request $request)
    {
        $custno = trim((string) $request->query('custno'));
        $itemno = trim((string) $request->query('itemno'));

        if ($custno === '' || $itemno === '') {
            return response()->json(['found' => false, 'rows' => []]);
        }

        $query = Saleinfo::query()
            ->whereRaw('TRIM(CustNo) = ?', [$custno])
            ->whereRaw('TRIM(ITEMNO) = ?', [$itemno]);

        // แก้ไขอยู่ → ไม่ต้องแสดงแถวตัวเองในประวัติ
        if ($request->filled('exclude_id')) {
            $query->where('id', '!=', (int) $request->query('exclude_id'));
        }

        $rows = $query
            ->orderByRaw('COALESCE(`DATE`, AuthDate) DESC')   // uprice ไม่มี NotifyDate
            ->orderByDesc('id')
            ->get();

        $out = $rows->map(function ($r) {
            return [
                // NotifyDate / MOQ ถอดออกจากตารางประวัติแล้ว (07/09/2569)
                'id'     => $r->id,
                'DATE'   => $r->DATE ? Carbon::parse($r->DATE)->format('d/m/Y') : '',
                'ITEMNO' => $r->ITEMNO,
                'PRICE'  => $r->PRICE,
                'REM1'   => $r->REM1,
            ];
        });

        return response()->json(['found' => $out->isNotEmpty(), 'rows' => $out]);
    }

    /**
     * GET — สั่งซื้อล่าสุดของ "ลูกค้าคนนี้ + สินค้าชิ้นนี้" จากใบสั่งซื้อ (JSON) — 12/10/2569
     *
     * เติมกล่อง "สั่งซื้อล่าสุด (เฉพาะเบอร์นี้)" ในฟอร์มกำหนดราคา (ตามจอ Access เดิม)
     *   Lot ล่าสุด          = `suborder.Lotno` ของใบล่าสุด (`morder.Mdate`) ที่มี Lot แล้ว
     *   วันที่ส่งมอบล่าสุด   = `suborder.DVDate` (วันที่ลูกค้าได้รับ) ที่ใหม่ที่สุด
     *   เกิน 3 ปี            = วันที่ส่งมอบล่าสุดห่างจากวันนี้เกิน 3 ปี
     * ไม่พบในใบสั่งซื้อ → ค้นสำรองจากตาราง `lastlott` ของระบบเดิม (07/12/2569)
     * อ่านอย่างเดียว — ไม่พบทั้ง 2 ที่ = found: false
     */
    public function lastOrder(Request $request)
    {
        $custno = trim((string) $request->query('custno'));
        $itemno = trim((string) $request->query('itemno'));

        if ($custno === '' || $itemno === '') {
            return response()->json(['found' => false]);
        }

        $base = function () use ($custno, $itemno) {
            return DB::table('suborder as s')
                ->join('morder as m', 'm.Orderno', '=', 's.Orderno')
                ->where('m.Custno', $custno)
                ->where('s.Itemno', $itemno);
        };

        // ยืนราคาถึงวันที่ (26/10/2569) — zcustprice.enddate ของคู่ ลูกค้า + สินค้า (ตัวเดียวกับฟอร์มขออนุมัติราคาพิเศษ)
        $validTo = DB::table('zcustprice')
            ->where('custno', $custno)
            ->where('colorno', $itemno)
            ->max('enddate');
        $validTo = $validTo ? Carbon::parse($validTo) : null;
        $validToOut = [
            'valid_to'         => $validTo ? $validTo->format('d/m/Y') : null,
            'valid_to_expired' => $validTo ? $validTo->lt(now()->startOfDay()) : false,
        ];

        if (!$base()->exists()) {
            // ไม่พบในใบสั่งซื้อ → ค้นสำรองจากตาราง lastlott ของระบบเดิม (07/12/2569 ตามที่ผู้ใช้สั่ง)
            //   lastlott = 1 แถวต่อคู่ (custno, itemno): LastLot = Lot ล่าสุด · LastSend = วันที่ส่งมอบล่าสุด
            //   เทียบแบบ TRIM เพราะข้อมูลเดิมมีช่องว่างปน · ตอบ source = 'lastlott' ให้จอบอกที่มา
            $legacy = DB::table('lastlott')
                ->whereRaw('TRIM(custno) = ?', [$custno])
                ->whereRaw('TRIM(itemno) = ?', [$itemno])
                ->orderByDesc('LastSend')
                ->first(['LastLot', 'LastSend']);

            if ($legacy) {
                $sent = $legacy->LastSend ? Carbon::parse($legacy->LastSend) : null;

                return response()->json([
                    'found'        => true,
                    'source'       => 'lastlott',
                    'lot'          => trim((string) $legacy->LastLot) ?: null,
                    'delivered'    => $sent ? $sent->format('d/m/y') : null,
                    'over_3_years' => self::olderThan3Years($sent),
                ] + $validToOut);
            }

            // ไม่พบ ≠ เกิน 3 ปี — ระบบมีใบสั่งซื้อย้อนหลังได้แค่ตั้งแต่ใบแรกใน morder (04/12/2569)
            // จอแสดง "ไม่พบประวัติการสั่งซื้อ (ข้อมูลตั้งแต่ mm/yyyy)"
            $since = DB::table('morder')->min('Mdate');

            return response()->json([
                'found'      => false,
                'data_since' => $since ? Carbon::parse($since)->format('m/Y') : null,
            ] + $validToOut);
        }

        // ใบล่าสุดมักยังไม่ได้ออก Lot → เอา Lot ของใบล่าสุด "ที่มี Lot แล้ว"
        $lot = $base()
            ->whereNotNull('s.Lotno')
            ->where('s.Lotno', '<>', '')
            ->orderByDesc('m.Mdate')
            ->orderByDesc('s.Runno')
            ->value('s.Lotno');

        $delivered = $base()->max('s.DVDate');
        $delivered = $delivered ? Carbon::parse($delivered) : null;

        // มีใบสั่งซื้อแล้วแต่ยังไม่มี Lot / วันที่ส่งมอบ (เช่นใบใหม่ที่เพิ่งอนุมัติ) → เติมช่องที่ว่างจาก lastlott
        // ของระบบเดิม แยกทีละช่อง · ใบใหม่มีค่าเมื่อไหร่ใช้ของใบใหม่ (08/12/2569 ตามที่ผู้ใช้สั่ง — ใบ HI59114)
        $legacyUsed = false;
        if (($lot === null || trim((string) $lot) === '') || !$delivered) {
            $legacy = DB::table('lastlott')
                ->whereRaw('TRIM(custno) = ?', [$custno])
                ->whereRaw('TRIM(itemno) = ?', [$itemno])
                ->orderByDesc('LastSend')
                ->first(['LastLot', 'LastSend']);

            if ($legacy) {
                if (($lot === null || trim((string) $lot) === '') && trim((string) $legacy->LastLot) !== '') {
                    $lot = trim((string) $legacy->LastLot);
                    $legacyUsed = true;
                }
                if (!$delivered && $legacy->LastSend) {
                    $delivered = Carbon::parse($legacy->LastSend);
                    $legacyUsed = true;
                }
            }
        }

        return response()->json([
            'found'      => true,
            'source'     => 'order',
            'legacy'     => $legacyUsed,
            'lot'        => $lot,
            'delivered'  => $delivered ? $delivered->format('d/m/y') : null,
            'over_3_years' => self::olderThan3Years($delivered),
        ] + $validToOut);
    }

    /**
     * วันที่ส่งมอบล่าสุดเก่ากว่า 3 ปีไหม — เทียบเฉพาะ "วันที่" ไม่คิดเวลา (07/12/2569 ตามที่ผู้ใช้สั่ง)
     * เส้นแบ่ง = วันนี้ย้อนหลัง 3 ปี · ส่งมอบตรงวันเส้นแบ่งพอดี = ไม่เกิน · ไม่มีวันส่งมอบ = false
     */
    /**
     * วันที่ส่งมอบล่าสุดของคู่ ลูกค้า + สินค้า — กติกาเดียวกับกล่อง "สั่งซื้อล่าสุด" ใน lastOrder()
     * MAX(suborder.DVDate) ของใบสั่งซื้อ · ไม่มี → lastlott.LastSend ของระบบเดิม (legacy = true)
     * ใช้ร่วมกับแถบเตือน Match เกิน 3 ปีในฟอร์มใบสั่งซื้อ (09/12/2569 ตามที่ผู้ใช้สั่ง)
     */
    public static function lastDelivery(string $custno, string $itemno): array
    {
        $custno = trim($custno);
        $itemno = trim($itemno);
        if ($custno === '' || $itemno === '') {
            return ['date' => null, 'legacy' => false];
        }

        $dv = DB::table('suborder as s')
            ->join('morder as m', 'm.Orderno', '=', 's.Orderno')
            ->where('m.Custno', $custno)
            ->where('s.Itemno', $itemno)
            ->max('s.DVDate');
        if ($dv) {
            return ['date' => Carbon::parse($dv), 'legacy' => false];
        }

        $sent = DB::table('lastlott')
            ->whereRaw('TRIM(custno) = ?', [$custno])
            ->whereRaw('TRIM(itemno) = ?', [$itemno])
            ->max('LastSend');

        return $sent
            ? ['date' => Carbon::parse($sent), 'legacy' => true]
            : ['date' => null, 'legacy' => false];
    }

    public static function olderThan3Years(?Carbon $date): bool
    {
        if (!$date) {
            return false;
        }

        return $date->copy()->startOfDay()->lt(now()->startOfDay()->subYears(3));
    }

    /**
     * POST — เพิ่มราคาใหม่
     */
    public function insert(Request $request)
    {
        // เพิ่มราคาใหม่ได้เฉพาะ MK Admin (แผนก MK + role "MK Admin") (08/12/2569) — กันยิง endpoint ตรง
        if (!CustomerController::canEditCustomerMain()) {
            return response()->json(['error' => 'กำหนดราคาได้เฉพาะ MK Admin'], 403);
        }

        $error = $this->validateForm($request);
        if ($error) {
            return response()->json(['error' => $error], 422);
        }

        // แต่ละครั้งที่กำหนด/ปรับราคา = 1 แถว → เก็บเป็นประวัติการปรับราคา
        // (ไม่เช็คซ้ำคู่ลูกค้า/สินค้า เพราะต้องการให้มีได้หลายแถวต่อคู่)
        try {
            $row = $this->extractForm($request);
            $row['AuthDate'] = now();   // เวลาที่บันทึกราคานี้

            $saleinfo = Saleinfo::create($row);

            return response()->json(['ok' => true, 'id' => $saleinfo->id]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST — แก้ไขราคาเดิม (ระบุด้วย id)
     */
    public function update(Request $request)
    {
        // แก้ไขราคาที่บันทึกแล้วได้เฉพาะ MK Admin (02/11/2569) — กันยิง endpoint ตรง
        // 08/12/2569: เกณฑ์เปลี่ยนเป็นแผนก MK + role "MK Admin" (เดิม role Admin)
        if (!CustomerController::canEditCustomerMain()) {
            return response()->json(['error' => 'แก้ไขราคาได้เฉพาะ MK Admin'], 403);
        }

        $row = Saleinfo::find($request->id);
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $error = $this->validateForm($request);
        if ($error) {
            return response()->json(['error' => $error], 422);
        }

        try {
            $data = $this->extractForm($request);
            $data['AuthDate'] = now();   // เวลาที่แก้ราคาล่าสุด

            // ไม่ใช่แผนก IT → คงค่า 3 ช่องนี้ตามของเดิม ไม่สนค่าที่ส่งมา (26/10/2569)
            if (!self::canEditKeyFields()) {
                foreach (self::KEY_FIELDS as $col) {
                    $data[$col] = $row->{$col};
                }
            }

            $row->update($data);

            return response()->json(['ok' => true, 'id' => $row->id]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST — ลบราคา (ระบุด้วย id)
     */
    public function destroy(Request $request)
    {
        // ลบราคาได้เฉพาะแผนก IT (26/10/2569) — กันยิง endpoint ตรง
        if (!self::canEditKeyFields()) {
            return response()->json(['error' => 'ลบราคาได้เฉพาะแผนก IT'], 403);
        }

        $row = Saleinfo::find($request->id);
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        try {
            $row->delete();

            return response()->json(['ok' => true]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // ────────────────────────────────────────────────────────────────
    //  Helpers
    // ────────────────────────────────────────────────────────────────

    /** ช่องที่ตอนแก้ไขราคา แก้ได้เฉพาะแผนก IT (26/10/2569) */
    private const KEY_FIELDS = ['CustNo', 'st_code', 'ITEMNO'];

    /** ผู้ล็อกอินเป็นพนักงานแผนก IT (emp.dept = 'IT') หรือไม่ */
    private static function canEditKeyFields(): bool
    {
        // ITAdmin ผ่านทุกด่าน (08/12/2569)
        if (AccessControl::isItAdmin()) {
            return true;
        }

        $account = AccessControl::currentAccount();

        return $account instanceof Emp && strtoupper(trim((string) $account->dept)) === 'IT';
    }

    /**
     * ตรวจช่องบังคับ (ตรงกับ required ในฟอร์ม) — คืนข้อความ error หรือ null ถ้าผ่าน
     */
    private function validateForm(Request $request): ?string
    {
        if (trim((string) $request->CustNo) === '') {
            return 'รหัสลูกค้าห้ามว่าง';
        }
        if (trim((string) $request->st_code) === '') {
            return 'ชื่อสินค้าห้ามว่าง';
        }
        if ($request->PRICE === null || $request->PRICE === '') {
            return 'ราคาห้ามว่าง';
        }
        if (!is_numeric($request->PRICE)) {
            return 'ราคาต้องเป็นตัวเลข';
        }

        return null;
    }

    /**
     * ดึงเฉพาะคอลัมน์ที่รับได้จากฟอร์ม + แปลงชนิดข้อมูลให้ตรงกับตาราง
     */
    private function extractForm(Request $request): array
    {
        $row = [];
        foreach (self::COLUMNS as $col) {
            $row[$col] = $request->input($col);
        }

        $row['CustNo']  = trim((string) $row['CustNo']);
        $row['st_code'] = trim((string) $row['st_code']);
        // รหัสสินค้าไม่ได้กรอก → ใช้ชื่อสินค้าแทน (ในข้อมูลเก่าสองช่องนี้มักตรงกัน)
        $row['ITEMNO']  = trim((string) $row['ITEMNO']) ?: $row['st_code'];

        $row['DATE']  = $this->parseDate($row['DATE']);
        $row['PRICE'] = $row['PRICE'] !== null && $row['PRICE'] !== '' ? (float) $row['PRICE'] : null;

        // NotifyDate / MOQ ถอดออกจากฟอร์มแล้ว (07/09/2569) — `uprice` ไม่มีคอลัมน์นี้
        // ถ้าจะเปิดใช้ในอนาคตต้องเพิ่มคอลัมน์เข้าตารางก่อน แล้วคืนชื่อเข้า self::COLUMNS:
        // $row['NotifyDate'] = $this->parseDate($row['NotifyDate']);
        // $row['MOQ']        = $row['MOQ'] !== null && $row['MOQ'] !== '' ? (float) $row['MOQ'] : null;

        // NoAcp ปิดไว้ก่อน — ช่องในฟอร์มถูกคอมเมนต์ไว้ ค่าที่บันทึกจะเป็น default 0 ของตาราง
        // เปิดใช้เมื่อลูกค้ายืนยันความหมายแล้ว (คืน 'NoAcp' เข้า COLUMNS ด้วย):
        // $row['NoAcp'] = $request->boolean('NoAcp') ? 1 : 0;   // checkbox ไม่ติ๊ก = ไม่ส่งค่ามา

        return $row;
    }

    /**
     * รับได้ทั้ง d/m/Y (flatpickr) และ Y-m-d — คืน Y-m-d หรือ null
     */
    private function parseDate(?string $input): ?string
    {
        if (empty($input)) return null;
        try { return Carbon::createFromFormat('d/m/Y', $input)->format('Y-m-d'); } catch (\Exception $e) {}
        try { return Carbon::createFromFormat('Y-m-d', $input)->format('Y-m-d'); } catch (\Exception $e) {}
        try { return Carbon::parse($input)->format('Y-m-d'); } catch (\Exception $e) {}

        return null;
    }

    private function applyFilters($query, Request $request): void
    {
        if (@$request->search) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('uprice.CustNo', 'LIKE', "%{$s}%")
                  ->orWhere('uprice.st_code', 'LIKE', "%{$s}%")
                  ->orWhere('uprice.ITEMNO', 'LIKE', "%{$s}%")
                  ->orWhere('c.name', 'LIKE', "%{$s}%");
            });
        }
        // กรองด้วย Label DB (uprice.Label — ข้อความบนฉลาก) — 12/10/2569
        $label = trim((string) $request->input('label', ''));
        if ($label !== '') {
            $query->where('uprice.Label', 'LIKE', "%{$label}%");
        }
        // ตัวกรองแยกรายช่อง (19/10/2569) — LIKE ต่อช่อง รวมกันแบบ AND
        $fields = [
            'f_custno'   => 'uprice.CustNo',
            'f_custname' => 'c.name',
            'f_stcode'   => 'uprice.st_code',
            'f_itemno'   => 'uprice.ITEMNO',
        ];
        foreach ($fields as $param => $column) {
            $v = trim((string) $request->input($param, ''));
            if ($v !== '') {
                $query->where($column, 'LIKE', "%{$v}%");
            }
        }
        if (@$request->date_from) {
            $d = $this->parseDate($request->date_from);
            if ($d) $query->whereDate('uprice.DATE', '>=', $d);
        }
        if (@$request->date_to) {
            $d = $this->parseDate($request->date_to);
            if ($d) $query->whereDate('uprice.DATE', '<=', $d);
        }
    }
}
