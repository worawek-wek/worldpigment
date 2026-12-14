<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Emp;
use App\Models\Qmast;
use App\Services\AccessControl;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class QuotationController extends Controller
{
    // ─── คอลัมน์หัวใบเสนอราคา (qmast) ที่รับจากฟอร์มได้ ───
    private const QMAST_COLUMNS = [
        'Qno', 'Qdate', 'PDtype', 'exam', 'EmpID', 'Custid', 'CustName',
        'Qremark', 'ValidFrom', 'Validto', 'Term', 'Engname', 'LeadTime', 'Revisedate',
        'letterhead',   // หัวกระดาษที่พิมพ์ (WPI/WPC/WH)
        // ── section หมายเหตุ (คอลัมน์ใหม่) ──
        'resin_price_note', 'delivery_place', 'delivery_term', 'remark_lang',
    ];

    // ─── คอลัมน์วันที่ใน qmast (input type=date ส่งมาเป็น Y-m-d) ───
    private const DATE_FIELDS = ['Qdate', 'ValidFrom', 'Validto', 'Revisedate'];

    // ชนิดสินค้าตระกูล masterbatch → preset เริ่มต้นแบบขั้นบันได (นอกนั้นถือเป็น compound)
    private const MB_FAMILY = ['MB', 'MP', 'RB', 'PO', 'SBR'];

    public function index(Request $request)
    {
        $data['page_url'] = 'quotation';
        $data['pdtypes'] = DB::table('pdtype')->get();
        $data['colRegistry'] = $this->colRegistry();  // คลังคอลัมน์ทั้งหมด (ให้ฟอร์มสร้างคอลัมน์)
        // รูปแบบตารางรายการที่เลือกได้ (1.1–2.3) — ฟอร์มใช้ตั้งคอลัมน์ของตารางกรอก
        $data['presets']      = $this->presets();
        $data['formatLabels'] = $this->formatLabels();
        return view('quotation.index', $data);
    }

    /**
     * GET — รายการใบเสนอราคา (qmast) + ชื่อลูกค้าจริงจากตาราง customer
     * (qmast.CustName ของข้อมูลเก่าภาษาไทยเสีย → ใช้ customer.name ผ่าน Custid แทน)
     */
    public function datatable(Request $request)
    {
        // ── การเรียง (state เดียว sort_col/sort_dir ใช้ร่วมกับ dropdown + คลิกหัวตาราง) ──
        // whitelist: key หัวตาราง → คอลัมน์/alias จริง (กัน SQL injection)
        $sortable = [
            'id'         => 'qmast.id',
            'Qdate'      => 'qmast.Qdate',
            'Custid'     => 'qmast.Custid',
            'PDtype'     => 'qmast.PDtype',
            'item_count' => 'agg.item_count',
            'total_net'  => 'agg.total_net',
        ];
        $sortKey = (string) $request->sort_col;
        $sortKey = isset($sortable[$sortKey]) ? $sortKey : 'id';   // default = id (ลำดับการเพิ่ม)
        $sortDir = strtolower((string) $request->sort_dir) === 'asc' ? 'asc' : 'desc';

        // จำนวนรายการ + มูลค่ารวม: ใช้ตารางสรุป (GROUP BY) แล้ว JOIN
        // — คำนวณครั้งเดียว เรียงได้เร็ว (แทน correlated subquery ที่ช้ามากตอน ORDER BY)
        $agg = DB::table('qdetail')
            ->select('Qno')
            ->selectRaw('COUNT(*) as item_count')
            ->selectRaw('COALESCE(SUM(QNet), 0) as total_net')
            ->groupBy('Qno');

        $results = Qmast::query()
            ->leftJoin('customer as c', 'qmast.Custid', '=', 'c.code')
            ->leftJoinSub($agg, 'agg', 'agg.Qno', '=', 'qmast.Qno')
            ->select('qmast.*', 'c.name as cust_name', 'c.nameEN as cust_nameEN')
            ->selectRaw('COALESCE(agg.item_count, 0) as item_count')
            ->selectRaw('COALESCE(agg.total_net, 0) as total_net')
            ->orderBy($sortable[$sortKey], $sortDir);
        // เรียงรองด้วย id ให้ลำดับคงที่เมื่อค่าคอลัมน์หลักซ้ำกัน
        if ($sortable[$sortKey] !== 'qmast.id') {
            $results->orderBy('qmast.id', 'desc');
        }

        $this->applyFilters($results, $request);

        // 25/11/2569 ตามที่ผู้ใช้สั่ง: โหมด "ตาราง DB" — แสดงคอลัมน์ดิบของ qmast ตามที่เก็บใน DB
        // (ตัวกรอง/การเรียง/แบ่งหน้าเหมือนเดิม แค่เลือกเฉพาะ qmast.*)
        $dbMode = $request->view_mode === 'db';
        if ($dbMode) {
            $results->select('qmast.*');
        }

        $limit = @$request['limit'] ?: 15;
        $results = $results->paginate($limit);

        $data['list_data'] = $results;
        $data['sort_col']  = $sortKey;
        $data['sort_dir']  = $sortDir;
        if ($dbMode) {
            // ลำดับคอลัมน์ตาม SELECT * (= ลำดับในตารางจริง) · ไม่มีแถว → ถาม schema แทน
            $first = $results->first();
            $data['db_columns'] = $first
                ? array_keys($first->getAttributes())
                : \Illuminate\Support\Facades\Schema::getColumnListing('qmast');
            return view('quotation.table-db', $data);
        }
        return view('quotation.table', $data);
    }

    /**
     * GET — รายชื่อลูกค้าทั้งหมดที่เคยมีใบเสนอราคา (ขั้นแรกของ flow ดูประวัติ)
     * คืน HTML partial ใส่ modal — กดลูกค้า 1 ราย → เปิดประวัติใบของรายนั้นต่อ
     */
    public function customers()
    {
        $list = Qmast::query()
            ->leftJoin('customer as c', 'qmast.Custid', '=', 'c.code')
            ->leftJoin('engname as en', 'en.code', '=', 'c.code') // 20/11/2569 ชื่ออังกฤษอยู่ที่ engname
            ->whereRaw("TRIM(COALESCE(qmast.Custid, '')) <> ''")
            ->selectRaw('TRIM(qmast.Custid) as custid')
            ->selectRaw("MAX(c.name) as name, MAX(COALESCE(NULLIF(TRIM(en.name), ''), c.nameEN)) as nameEN")
            ->selectRaw('COUNT(*) as qcount, MAX(qmast.Qdate) as last_date')
            ->groupBy(DB::raw('TRIM(qmast.Custid)'))
            ->orderByDesc('last_date')
            ->get();

        return view('quotation.customers', compact('list'));
    }

    /**
     * GET — ประวัติใบเสนอราคาทั้งหมดของลูกค้า 1 ราย (ระบุด้วย Custid)
     * คืน HTML partial ใส่ modal — ในรายการกดดูใบแต่ละใบต่อได้
     */
    public function history(Request $request)
    {
        $custid = trim((string) $request->query('custid', ''));
        if ($custid === '') {
            return response('ไม่พบรหัสลูกค้า', 404);
        }

        // ชื่อลูกค้าจริงจากตาราง customer (qmast.CustName เก่าภาษาไทยเสีย)
        $cust = DB::table('customer')->where('code', $custid)->first(['name', 'nameEN']);
        // 20/11/2569 ชื่ออังกฤษอ่าน engname ก่อน แล้ว fallback customer.nameEN
        if ($cust) {
            $cust->nameEN = trim((string) DB::table('engname')->where('code', $custid)->value('name')) ?: $cust->nameEN;
        }

        // ใบเสนอราคาทั้งหมดของลูกค้า + จำนวนรายการ/มูลค่ารวม (เหมือน datatable)
        $list = Qmast::query()
            ->whereRaw('TRIM(Custid) = ?', [$custid])
            ->select('qmast.*')
            ->selectRaw('(SELECT COUNT(*) FROM qdetail d WHERE d.Qno = qmast.Qno) as item_count')
            ->selectRaw('(SELECT COALESCE(SUM(d.QNet),0) FROM qdetail d WHERE d.Qno = qmast.Qno) as total_net')
            ->orderByDesc('qmast.Qdate')
            ->orderByDesc('qmast.Qno')
            ->get();

        return view('quotation.history', compact('custid', 'cust', 'list'));
    }

    /**
     * GET — ค้นชื่อลูกค้าจากรหัส (Custid) ในตาราง customer
     * คืน name (ไทย) + nameEN (อังกฤษ) ให้ฟอร์มเติมอัตโนมัติ
     */
    public function customerLookup($code)
    {
        $cust = DB::table('customer')->where('code', $code)->first(['name', 'nameEN', 'term']);

        if (!$cust) {
            return response()->json(['found' => false]);
        }

        // เครดิตของลูกค้า (customer.term เก็บ name_th ของ tb_credit_term) → หาข้อความอังกฤษ ให้ฉบับ EN (29/10/2569)
        // ค่าเดิมที่ไม่อยู่ในรายการ (เช่น "90 วัน") ไม่มีคำแปล = null → ฝั่งจอใช้ข้อความเดิม
        $term   = trim((string) $cust->term);

        // 08/12/2569 ตามที่ผู้ใช้สั่ง: ค่าเดิมแบบ "N วัน" ล้วน ๆ (เช่น "90 วัน") → "เครดิต N วัน นับจากวันส่งสินค้า"
        // แปลงเฉพาะค่าที่ส่งให้ใบเสนอราคา — ไม่แก้ customer.term · ค่าอื่น (CASH / "90 วัน IV" / WC,WH=…) คงเดิม
        $days = null;
        if (preg_match('/^(\d+)\s*วัน$/u', $term, $m)) {
            $days = (int) $m[1];
            $term = "เครดิต {$days} วัน นับจากวันส่งสินค้า";
        }

        $termEn = $term !== ''
            ? DB::table('tb_credit_term')->where('name_th', $term)->value('name_en')
            : null;
        if ($days !== null && !$termEn) {
            $termEn = "Net {$days} days after Delivery Date";   // จำนวนวันที่ไม่มีใน tb_credit_term (เช่น 75)
        }

        return response()->json([
            'found'   => true,
            'name'    => $cust->name,
            // ชื่ออังกฤษเก็บจริงที่ตาราง engname (customer.nameEN แทบไม่มีข้อมูล) → อ่าน engname ก่อน แล้ว fallback nameEN
            // (19/11/2569 — แบบเดียวกับฟอร์มฐานข้อมูลลูกค้า)
            'nameEN'  => trim((string) DB::table('engname')->where('code', $code)->value('name')) ?: $cust->nameEN,
            'term'    => $term,
            'term_en' => $termEn,
        ]);
    }

    /**
     * GET — ค้นข้อมูลสินค้าจากรหัส (Qitemno) จากใบเสนอราคาเก่า
     * คืนชื่อ + ราคา + รายละเอียดแยกย่อย (qdetail_ext) ที่ตรงกับคอลัมน์ในตาราง
     * ให้ฟอร์มเติมช่องที่ยังว่างอัตโนมัติ
     */
    public function itemLookup(Request $request)
    {
        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return response()->json(['found' => false]);
        }

        // ชื่อสินค้า = color ล่าสุดจาก testmain (จับคู่ด้วย CodeNo)
        $name = DB::table('testmain')
            ->whereRaw('TRIM(CodeNo) = ?', [$code])
            ->whereNotNull('color')->where('color', '<>', '')
            ->orderByDesc('id')
            ->value('color');

        // แถวราคาล่าสุด (มีราคาจริง) ของรหัสนี้ — ใช้ดึงราคา + ผูก breakdown
        $priceRow = DB::table('qdetail')
            ->whereRaw('TRIM(Qitemno) = ?', [$code])
            ->whereNotNull('QNet')
            ->orderByDesc('Qseq')
            ->first();

        if ($name === null && !$priceRow) {
            return response()->json(['found' => false]);
        }

        $cells = [];
        if ($name !== null && trim($name) !== '') {
            $cells['name'] = $name;
        }

        if ($priceRow) {
            $ext = DB::table('qdetail_ext')
                ->whereRaw('TRIM(Qno) = ?', [trim($priceRow->Qno)])
                ->where('Qseq', $priceRow->Qseq)
                ->first();

            $cells['price_kg']  = ($ext->price_kg  ?? null) ?? $priceRow->QPrice;
            $cells['price_vat'] = ($ext->price_vat ?? null) ?? $priceRow->QNet;

            // รายละเอียดแยกย่อย (ตรงกับคอลัมน์ในตาราง) จาก qdetail_ext
            if ($ext) {
                foreach (['delivery_qty', 'resin_price', 'process_fee', 'pigment_price', 'loss_pct',
                          'cur_process_fee', 'new_process_fee', 'cur_pigment_price', 'new_pigment_price',
                          'new_price', 'remark'] as $k) {
                    if ($ext->$k !== null && $ext->$k !== '') {
                        $cells[$k] = $ext->$k;
                    }
                }
            }
        }

        // ตัดค่าว่างออก
        $cells = array_filter($cells, fn ($v) => $v !== null && $v !== '');

        return response()->json(['found' => !empty($cells), 'cells' => $cells]);
    }

    /**
     * GET — เดาเลขที่ใบเสนอราคาถัดไป (แก้ไขได้ในฟอร์ม)
     * รูปแบบ = <prefix><ปีพ.ศ. 2 หลัก><running 4 หลัก> เช่น WH690325
     * หา running มากสุดของ prefix+ปีเดียวกัน แล้ว +1
     */
    public function nextQno(Request $request)
    {
        $prefix = strtoupper(trim($request->query('prefix', 'WH')));
        return response()->json(['qno' => $this->nextQnoFor($prefix)]);
    }

    private function nextQnoFor(string $prefix): string
    {
        // ปี พ.ศ. 2 หลัก (2026 → 2569 → "69")
        $yy = str_pad((Carbon::now()->year + 543) % 100, 2, '0', STR_PAD_LEFT);
        $head = $prefix . $yy;

        $max = (int) DB::table('qmast')
            ->whereRaw('TRIM(Qno) LIKE ?', [$head . '%'])
            ->selectRaw('MAX(CAST(SUBSTRING(TRIM(Qno), ?) AS UNSIGNED)) as m', [strlen($head) + 1])
            ->value('m');

        return $head . str_pad($max + 1, 4, '0', STR_PAD_LEFT);
    }

    // เลขที่ของใบที่คัดลอก: <เลขฐาน>/<n> — n = ลำดับ /n มากสุดของเลขฐานนี้ + 1 (เริ่ม /1)
    private function nextCopyQno(string $base): string
    {
        $max = DB::table('qmast')
            ->whereRaw('TRIM(Qno) LIKE ?', [str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $base) . '/%'])
            ->pluck('Qno')
            ->map(fn ($q) => preg_match('#/(\d+)$#', trim($q), $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return $base . '/' . ($max + 1);
    }

    // หัวกระดาษที่ใช้เป็น prefix ของเลขที่ได้
    private const LETTERHEADS = ['WH', 'WPC', 'WPI'];

    // session: เลขที่ใบที่ผู้ใช้คนนี้เพิ่งกดสร้าง — แก้ไขได้โดยไม่ต้องป้อนรหัสผ่านของผู้สร้าง (ผู้สร้างคือตัวเอง)
    private const FRESH_SESSION_KEY = 'quotation_fresh_qnos';

    /**
     * POST — กดปุ่ม "สร้างใบเสนอราคา" (26/10/2569 ตามที่ผู้ใช้สั่ง — แบบเดียวกับปุ่ม "เพิ่มใบสั่งซื้อใหม่" ของหน้า Order)
     * ออกเลขที่ตามหัวกระดาษแล้ว insert qmast ทันที ⇒ เปิดฟอร์มพร้อมกันหลายเครื่องก็ได้คนละเลข
     * (เดิมแค่อ่านเลขถัดไปมาโชว์ แล้วค่อยจองตอนกดบันทึก — หลายเครื่องเห็นเลขเดียวกัน)
     */
    public function create(Request $request)
    {
        $letterhead = strtoupper(trim((string) $request->input('letterhead', 'WH')));
        if (!in_array($letterhead, self::LETTERHEADS, true)) {
            return response()->json(['error' => 'หัวกระดาษไม่ถูกต้อง'], 422);
        }

        $account = AccessControl::currentAccount();
        $row = [
            'letterhead'  => $letterhead,
            'Qdate'       => now()->startOfDay(),
            'remark_lang' => 'th',
            'created_at'  => now(),
            'updated_at'  => now(),
        ];
        if ($account) {
            $row['created_by_type'] = $account instanceof Emp ? 'emp' : 'user';
            $row['created_by']      = (string) $account->getKey();
        }

        // 25/11/2569 ตามที่ผู้ใช้สั่ง: คัดลอกเป็นใบใหม่ → เลขที่ = เลขเดิม/1 (มี /1 แล้ว → /2, /3 …)
        // คัดลอกจากใบที่เป็น /n อยู่แล้ว → ใช้เลขฐานเดิม (WH698590/1 → WH698590/2 ไม่ใช่ /1/1)
        $copyFrom = trim((string) $request->input('copy_from', ''));
        $copyBase = $copyFrom !== '' ? preg_replace('#/\d+$#', '', $copyFrom) : '';

        for ($try = 0; $try < 5; $try++) {
            $qno = $copyBase !== '' ? $this->nextCopyQno($copyBase) : $this->nextQnoFor($letterhead);
            $id  = DB::table('qmast')->insertGetId($row + ['Qno' => $qno]);

            // qmast เป็น MyISAM (ล็อกแถวไม่ได้) และไม่มี unique index ที่ Qno
            // ⇒ ถ้ามีอีกเครื่องได้เลขเดียวกันไปก่อน (id น้อยกว่า) ให้ถอยแถวของเราแล้วขอเลขใหม่
            $clash = DB::table('qmast')->whereRaw('TRIM(Qno) = ?', [$qno])->where('id', '<', $id)->exists();
            if (!$clash) {
                $request->session()->push(self::FRESH_SESSION_KEY, $qno);
                return response()->json(['ok' => true, 'qno' => $qno]);
            }
            DB::table('qmast')->where('id', $id)->delete();
        }

        return response()->json(['error' => 'ออกเลขที่ใบเสนอราคาไม่สำเร็จ กรุณาลองใหม่'], 500);
    }

    /**
     * GET — รายละเอียดใบเสนอราคา 1 ใบ (อ่านอย่างเดียว) เป็น HTML ใส่ modal
     */
    public function show(Request $request)
    {
        $row = $this->findByQno($request->query('qno', ''));
        if (!$row) {
            return response('ไม่พบข้อมูล', 404);
        }

        $data = $this->loadQuotation($row);
        return view('quotation.show', $data);
    }

    /**
     * GET — ดึงข้อมูลใบเสนอราคา (หัว + รายการ) เป็น JSON ให้ฟอร์มแก้ไขเติม
     */
    public function edit(Request $request)
    {
        $row = $this->findByQno($request->query('qno', ''));
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $data = $this->loadQuotation($row);
        return response()->json([
            'header'     => $data['header'],
            'cust'       => $data['cust'],
            'items'      => $data['items'],
            'col_config' => $data['colConfig'],
            // ผู้สร้างใบ (null = ใบเก่าที่ไม่มีผู้สร้าง/หาบัญชีไม่เจอ → แก้ไขได้โดยไม่ต้องป้อนรหัสผ่าน)
            'creator'    => ($c = $this->creatorOf($row)) ? ['name' => $c['name']] : null,
        ]);
    }

    /**
     * GET — หน้าพิมพ์ใบเสนอราคา
     */
    public function print(Request $request)
    {
        $row = $this->findByQno($request->query('qno', ''));
        if (!$row) {
            return response('ไม่พบข้อมูล', 404);
        }

        $data = $this->loadQuotation($row);
        // ตอนพิมพ์: โชว์เฉพาะคอลัมน์ที่มีการกรอกจริง (col_config ใน DB ไม่ถูกแตะ)
        $data['colConfig'] = $this->pruneEmptyCols($data['colConfig'], $data['items']);
        $data['colConfig'] = $this->currencyColConfig($data['colConfig'], $row->Custid ?? null);
        return view('quotation.print', $data);
    }

    /**
     * POST — ตัวอย่างพิมพ์จากฟอร์มที่ "ยังไม่บันทึก"
     * ประกอบข้อมูลจาก request แล้ว render view เดียวกับพิมพ์จริง (quotation.print)
     * โดยไม่แตะ DB (มี lookup pdtype อ่านอย่างเดียวเท่านั้น) — หน้าตาตรงกับพิมพ์จริง 100%
     */
    public function printPreview(Request $request)
    {
        $items = $this->parseItemsPayload($request);

        // หัวใบจากฟอร์ม — เติม key ตาม QMAST_COLUMNS ให้ครบ (กัน undefined property ใน view)
        $headerArr = $this->extractHeader($request);
        $header = (object) array_merge(array_fill_keys(self::QMAST_COLUMNS, null), $headerArr);
        // คอลัมน์ที่แสดง — ตามรูปแบบที่เลือก หรือ derive จากรายการที่กรอก (เหมือนตอนบันทึก)
        $header->col_config = json_encode($this->buildColConfig($request, $items), JSON_UNESCAPED_UNICODE);

        // สร้างรายการสำหรับ view: cells (map แบน key => value) จากค่าที่ฟอร์มส่งมา
        // ข้ามแถวว่างทั้งบรรทัด (ไม่มีทั้งรหัสและชื่อ) เหมือน saveItems
        $reg = $this->colRegistry();
        $itemsForView = [];
        foreach ($items as $it) {
            if (trim((string) ($it['code'] ?? '')) === '' && trim((string) ($it['name'] ?? '')) === '') {
                continue;
            }
            $cells = [];
            foreach ($reg as $k => $meta) {
                $cells[$k] = $it[$k] ?? null;
            }
            $itemsForView[] = (object) ['cells' => $cells];
        }

        // ชื่อลูกค้า/อังกฤษ ใช้ค่าจากฟอร์มโดยตรง (ไม่ query DB)
        $cust = (object) [
            'name'   => $request->input('CustName'),
            'nameEN' => $request->input('Engname'),
        ];

        // ชนิดสินค้า — lookup อ่านอย่างเดียว (ไม่มีก็ fallback เป็นรหัส PDtype ใน view)
        $pdtype = $header->PDtype
            ? DB::table('pdtype')->where('PDType', $header->PDtype)->first()
            : null;

        $colConfig = $this->resolveColConfig($header);
        $revisionKeys = ['cur_process_fee', 'new_process_fee', 'cur_pigment_price', 'new_pigment_price', 'new_price'];
        $isRevision = false;
        foreach ($colConfig as $c) {
            if (in_array($c['key'], $revisionKeys, true)) { $isRevision = true; break; }
        }

        $otherNotes = [];
        if (!empty($header->other_notes)) {
            $decoded = json_decode($header->other_notes, true);
            if (is_array($decoded)) {
                $otherNotes = $decoded;
            }
        }

        $emp = $this->empInfo($header->EmpID ?? null);   // ชื่อ + รูปลายเซ็นผู้เสนอราคา

        return view('quotation.print', [
            'header'      => $header,
            'cust'        => $cust,
            'items'       => $itemsForView,
            'pdtype'      => $pdtype,
            'isRevision'  => $isRevision,
            // ตอนพิมพ์: โชว์เฉพาะคอลัมน์ที่มีการกรอกจริง (ให้ตรงกับหน้าพิมพ์จริง)
            'colConfig'   => $this->currencyColConfig($this->pruneEmptyCols($colConfig, $itemsForView), $header->Custid ?? null),
            'colRegistry' => $reg,
            'otherNotes'  => $otherNotes,
            'empName'     => $emp['name'],
            'empSign'     => $emp['sign'],                    // URL รูปลายเซ็น (ไม่มี = null)
            'empDept'     => $emp['dept'],                    // คำอธิบายแผนก (ไม่มี = null)
            'empNameEn'   => $emp['name_en'],                 // ชื่ออังกฤษ (ฉบับ en)
            'empPost'     => $emp['post'],                    // ตำแหน่ง (ฉบับ en)
        ]);
    }

    /**
     * POST — สร้างใบเสนอราคาใหม่ (qmast + qdetail)
     */
    public function insert(Request $request)
    {
        $qno = trim((string) $request->Qno);
        if ($qno === '') {
            return response()->json(['error' => 'เลขที่ใบเสนอราคาห้ามว่าง'], 422);
        }
        if ($this->qnoExists($qno)) {
            return response()->json(['error' => "เลขที่ใบเสนอราคา {$qno} มีอยู่แล้ว"], 422);
        }

        try {
            DB::beginTransaction();

            $items = $this->parseItemsPayload($request);

            $header = $this->extractHeader($request);
            $header['Qno'] = $qno;
            // ผู้สร้างใบ = บัญชีที่ล็อกอินอยู่ (12/10/2569) — ตอนแก้ไขต้องป้อนรหัสผ่านของบัญชีนี้
            $account = AccessControl::currentAccount();
            if ($account) {
                $header['created_by_type'] = $account instanceof Emp ? 'emp' : 'user';
                $header['created_by']      = (string) $account->getKey();
            }
            $header['col_config'] = json_encode($this->buildColConfig($request, $items), JSON_UNESCAPED_UNICODE);
            // timestamps (ใช้ Query Builder → ตั้งเอง; Eloquent ไม่ได้จัดการให้)
            $header['created_at'] = $header['updated_at'] = now();
            DB::table('qmast')->insert($header);

            $this->saveItems($qno, $items, self::isUsdCustomer($header['Custid'] ?? null));

            DB::commit();
            return response()->json(['ok' => true, 'qno' => $qno]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST — อัพเดทใบเสนอราคา (ระบุด้วย qno เดิม; รายการแทนที่ทั้งชุด)
     */
    public function update(Request $request)
    {
        $row = $this->findByQno($request->qno);
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $qno = trim((string) $row->Qno);

        // ต้องป้อนรหัสผ่านของ "ผู้สร้างใบ" ก่อนแก้ไข (12/10/2569) — ตรวจที่ server ก่อนแตะ DB
        if ($deny = $this->creatorPasswordError($request, $row, $qno)) {
            return $deny;
        }

        try {
            DB::beginTransaction();

            $items = $this->parseItemsPayload($request);

            $header = $this->extractHeader($request);
            unset($header['Qno']);   // ไม่ให้เปลี่ยนเลขที่ (เป็น key ทางธุรกิจ)
            $header['col_config'] = json_encode($this->buildColConfig($request, $items), JSON_UNESCAPED_UNICODE);
            $header['updated_at'] = now();   // timestamps (Query Builder → ตั้งเอง)
            DB::table('qmast')->whereRaw('TRIM(Qno) = ?', [$qno])->update($header);

            // แทนที่รายการทั้งชุด: ลบของเดิม (รวมราคาแยกย่อย) แล้ว insert ใหม่
            DB::table('qdetail')->whereRaw('TRIM(Qno) = ?', [$qno])->delete();
            DB::table('qdetail_ext')->whereRaw('TRIM(Qno) = ?', [$qno])->delete();
            $this->saveItems($qno, $items, self::isUsdCustomer($header['Custid'] ?? $row->Custid));

            DB::commit();
            return response()->json(['ok' => true, 'qno' => $qno]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * POST — ลบใบเสนอราคา (หัว + รายการ)
     */
    public function destroy(Request $request)
    {
        $row = $this->findByQno($request->qno);
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $qno = trim((string) $row->Qno);

        // ลบ = ต้องป้อนรหัสผ่านของผู้สร้างใบ เหมือนตอนแก้ไข (26/10/2569 — เพิ่มพร้อมปุ่มลบบนหน้าจอ)
        if ($deny = $this->creatorPasswordError($request, $row, $qno)) {
            return $deny;
        }

        try {
            DB::beginTransaction();
            DB::table('qdetail')->whereRaw('TRIM(Qno) = ?', [$qno])->delete();
            DB::table('qdetail_ext')->whereRaw('TRIM(Qno) = ?', [$qno])->delete();
            DB::table('qmast')->whereRaw('TRIM(Qno) = ?', [$qno])->delete();
            DB::commit();
            return response()->json(['ok' => true]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // ────────────────────────────────────────────────────────────────
    //  Helpers
    // ────────────────────────────────────────────────────────────────

    /**
     * ตรวจรหัสผ่านของผู้สร้างใบ (ใช้ทั้ง update / destroy) — ผ่าน = null, ไม่ผ่าน = 422 + bad_password
     * ไม่ต้องตรวจเมื่อ: ใบเก่าที่ไม่มีผู้สร้าง/บัญชีผู้สร้างถูกลบ (ไม่มีรหัสให้ตรวจ)
     *                 หรือใบที่ผู้ใช้คนนี้เพิ่งกดสร้างใน session นี้ (create() — ผู้สร้างคือตัวเอง, 26/10/2569)
     */
    private function creatorPasswordError(Request $request, $row, string $qno): ?\Illuminate\Http\JsonResponse
    {
        $creator = $this->creatorOf($row);
        $fresh = in_array($qno, (array) $request->session()->get(self::FRESH_SESSION_KEY, []), true);
        if (!$creator || $fresh) {
            return null;
        }

        $password = (string) $request->input('creator_password', '');
        if ($password === '') {
            return response()->json([
                'error' => 'กรุณาป้อนรหัสผ่านของผู้สร้างใบเสนอราคา (' . $creator['name'] . ')',
                'bad_password' => true,
                'creator' => $creator['name'],
            ], 422);
        }
        if (!Hash::check($password, (string) $creator['password'])) {
            return response()->json([
                'error' => 'รหัสผ่านของผู้สร้างใบเสนอราคาไม่ถูกต้อง',
                'bad_password' => true,
                'creator' => $creator['name'],
            ], 422);
        }
        return null;
    }

    /**
     * ค้น qmast จาก Qno (เทียบแบบ trim เพราะข้อมูลเก่าบางตัวมีช่องว่างนำหน้า)
     */
    private function findByQno(?string $qno)
    {
        $qno = trim((string) $qno);
        if ($qno === '') {
            return null;
        }
        return Qmast::whereRaw('TRIM(Qno) = ?', [$qno])->first();
    }

    private function qnoExists(string $qno): bool
    {
        return DB::table('qmast')->whereRaw('TRIM(Qno) = ?', [trim($qno)])->exists();
    }

    /**
     * เลือก preset เริ่มต้นของใบเก่าที่ยังไม่มี col_config — derive จาก PDtype
     * (ตระกูล MB → 1.1, นอกนั้น compound → 1.2)
     */
    private function resolveFormat($header): string
    {
        $pd = trim((string) $header->PDtype);
        return in_array($pd, self::MB_FAMILY, true) ? '1.1' : '1.2';
    }

    /**
     * โหลดใบเสนอราคา 1 ใบ (หัว + ชื่อลูกค้าจริง + รายการ + ราคาแยกย่อย) สำหรับ show/edit/print
     */
    private function loadQuotation($row): array
    {
        $qno = trim((string) $row->Qno);

        $cust = DB::table('customer')
            ->where('code', $row->Custid)
            ->first(['name', 'nameEN']);
        // 20/11/2569 ชื่ออังกฤษอ่าน engname ก่อน (customer.nameEN แทบว่าง → PDF ฉบับ EN เคยออกชื่อไทย)
        if ($cust) {
            $cust->nameEN = trim((string) DB::table('engname')->where('code', $row->Custid)->value('name')) ?: $cust->nameEN;
        }

        $items = DB::table('qdetail')
            ->whereRaw('TRIM(Qno) = ?', [$qno])
            ->orderBy('Qseq')
            ->get();

        // แนบราคาแยกย่อย (qdetail_ext) + สร้างค่าแบน (cells) ต่อรายการ
        $ext = DB::table('qdetail_ext')
            ->whereRaw('TRIM(Qno) = ?', [$qno])
            ->get()->keyBy('Qseq');
        foreach ($items as $it) {
            $it->ext = $ext->get($it->Qseq);
            $it->cells = $this->itemCells($it);
        }

        $pdtype = DB::table('pdtype')->where('PDType', $row->PDtype)->first();

        $colConfig = $this->resolveColConfig($row);

        // ประเภทจดหมาย = "ปรับราคา" ถ้าใบนี้มีคอลัมน์ราคาปัจจุบัน/ปัจจุบัน-ใหม่ ไม่งั้น "เสนอราคา"
        $revisionKeys = ['cur_process_fee', 'new_process_fee', 'cur_pigment_price', 'new_pigment_price', 'new_price'];
        $isRevision = false;
        foreach ($colConfig as $c) {
            if (in_array($c['key'], $revisionKeys, true)) { $isRevision = true; break; }
        }

        // หมายเหตุอื่น (JSON array) → array ให้ view วนแสดง
        $otherNotes = [];
        if (!empty($row->other_notes)) {
            $decoded = json_decode($row->other_notes, true);
            if (is_array($decoded)) {
                $otherNotes = $decoded;
            }
        }

        $emp = $this->empInfo($row->EmpID ?? null);   // ชื่อ + รูปลายเซ็นผู้เสนอราคา

        return [
            'header'      => $row,
            'cust'        => $cust,
            'items'       => $items,
            'pdtype'      => $pdtype,
            'isRevision'  => $isRevision,                     // true = แจ้งปรับราคา
            'colConfig'   => $colConfig,                      // คอลัมน์ที่แสดง
            'colRegistry' => $this->colRegistry(),
            'otherNotes'  => $otherNotes,                     // หมายเหตุอื่น (section หมายเหตุ)
            'empName'     => $emp['name'],
            'empSign'     => $emp['sign'],                    // URL รูปลายเซ็น (ไม่มี = null)
            'empDept'     => $emp['dept'],                    // คำอธิบายแผนก (ไม่มี = null)
            'empNameEn'   => $emp['name_en'],                 // ชื่ออังกฤษ (ฉบับ en)
            'empPost'     => $emp['post'],                    // ตำแหน่ง (ฉบับ en)
        ];
    }

    /**
     * ข้อมูลผู้เสนอราคา (ชื่อ + รูปลายเซ็น) — lookup จากรหัสพนักงาน (qmast.EmpID → emp.empno)
     * EmpID เก็บเป็น int ส่วน emp.empno เป็น varchar ที่เก็บเลขรหัส (เช่น 9013 = "9013")
     * ไม่พบ/ว่าง → คืน null ทั้งคู่ (view จะเว้นช่องเซ็นชื่อไว้เปล่า ๆ)
     *
     * dept = คำอธิบายแผนก (tb_departments.description) ของ emp.dept — แสดงใต้ชื่อบนหน้าพิมพ์ (19/10/2569)
     *
     * @return array{name: ?string, sign: ?string, dept: ?string}  sign = URL รูปลายเซ็น (ไม่มี = null)
     */
    private function empInfo($empId): array
    {
        $none = ['name' => null, 'sign' => null, 'dept' => null, 'name_en' => null, 'post' => null];

        $empId = trim((string) $empId);
        if ($empId === '') {
            return $none;
        }
        $e = DB::table('emp')->where('empno', $empId)->first(['empname', 'empsur', 'signature', 'dept', 'sname_e', 'spost']);
        if (!$e) {
            return $none;
        }
        $name   = trim(($e->empname ?? '') . ' ' . ($e->empsur ?? ''));
        $nameEn = trim((string) ($e->sname_e ?? ''));
        $post   = trim((string) ($e->spost ?? ''));

        return [
            'name'    => $name !== '' ? $name : null,
            'sign'    => $this->signatureUrl($e->signature ?? null),
            'dept'    => $this->deptDescription($e->dept ?? null),
            // ฉบับภาษาอังกฤษ (29/10/2569): ชื่อ-นามสกุลอังกฤษ (emp.sname_e) + ตำแหน่ง (emp.spost)
            'name_en' => $nameEn !== '' ? $nameEn : null,
            'post'    => $post !== '' ? $post : null,
        ];
    }

    /**
     * emp.dept (ชื่อแผนก เช่น "MK") → tb_departments.description (เช่น "การตลาด")
     * ไม่มี description → ใช้ชื่อแผนกแทน · ไม่พบ/ว่าง → null
     */
    private function deptDescription($dept): ?string
    {
        $dept = trim((string) $dept);
        if ($dept === '') {
            return null;
        }
        $desc = trim((string) DB::table('tb_departments')->where('name', $dept)->value('description'));

        return $desc !== '' ? $desc : $dept;
    }

    /**
     * ผู้สร้างใบเสนอราคา (qmast.created_by_type + created_by) — ชื่อ + รหัสผ่าน (hash) ของบัญชีนั้น
     * created_by_type: 'emp' = พนักงาน (created_by = emp.empno) · 'user' = admin (created_by = users.id)
     * ใบเก่าที่ไม่ได้เก็บผู้สร้าง / หาบัญชีไม่เจอ / บัญชีไม่มีรหัสผ่าน → null
     *
     * @return array{name: string, password: string}|null
     */
    private function creatorOf($row): ?array
    {
        $type = trim((string) ($row->created_by_type ?? ''));
        $key  = trim((string) ($row->created_by ?? ''));
        if ($type === '' || $key === '') {
            return null;
        }

        if ($type === 'emp') {
            $e = DB::table('emp')->where('empno', $key)->first(['empno', 'empname', 'empsur', 'password']);
            if (!$e) {
                return null;
            }
            $name = trim(($e->empname ?? '') . ' ' . ($e->empsur ?? ''));
            // ไม่แสดงรหัสพนักงานต่อท้ายชื่อ (ผู้ใช้สั่ง 12/10/2569) — ใช้รหัสเฉพาะเมื่อพนักงานไม่มีชื่อ
            $name = $name !== '' ? $name : $e->empno;
            $hash = $e->password;
        } else {
            $u = DB::table('users')->where('id', $key)->first(['name', 'username', 'password']);
            if (!$u) {
                return null;
            }
            $name = trim((string) ($u->name ?: $u->username));
            $hash = $u->password;
        }

        if (trim((string) $hash) === '') {
            return null;
        }

        return ['name' => $name, 'password' => (string) $hash];
    }

    /**
     * URL รูปลายเซ็นพนักงาน — emp.signature เก็บแค่ "ชื่อไฟล์"
     * ไฟล์จริงอยู่ public/upload/employees/ (อัปโหลดจากหน้าข้อมูลพนักงาน — EmpController)
     * ไม่มีไฟล์อยู่จริง → null เพื่อไม่ให้ใบเสนอราคาโชว์รูปแตก
     */
    private function signatureUrl(?string $file): ?string
    {
        $file = trim((string) $file);
        if ($file === '') {
            return null;
        }
        // ใช้เฉพาะชื่อไฟล์ — กันค่าที่มี path ปนมาเล็ดลอดออกนอกโฟลเดอร์ (path traversal)
        $file = basename($file);

        return is_file(public_path('upload/employees/' . $file))
            ? asset('upload/employees/' . rawurlencode($file))
            : null;
    }

    /**
     * ชื่อหัวคอลัมน์ (ไทย) เดิม → ชื่อใหม่ — 13/11/2569 ตามที่ผู้ใช้สั่ง
     * ใช้แปลงชื่อที่บันทึกไว้ใน qmast.col_config ของใบเก่า (ทั้งแบบ preset และแบบ registry)
     */
    private const LABEL_RENAMES = [
        'น้ำหนักส่งครั้งละ (กก)' => 'น้ำหนักต่อครั้ง (กก)',
        'ค่าผลิต ปัจจุบัน'       => 'ราคาปัจจุบัน',
        'ค่าผลิต (ปัจจุบัน)'     => 'ราคาปัจจุบัน',
        'ค่าแม่สี ปัจจุบัน'       => 'ค่าแม่สี',
        'ค่าแม่สี (ปัจจุบัน)'     => 'ค่าแม่สี',
        'ค่าผลิต ใหม่'          => 'ค่าผลิต',
        'ค่าผลิต (ใหม่)'        => 'ค่าผลิต',
        'ค่าแม่สี ใหม่'          => 'ราคาใหม่',
        'ค่าแม่สี (ใหม่)'        => 'ราคาใหม่',
        'รวมราคา (บาท/กก) ใหม่'  => 'รวม (บาท/กก)',
    ];

    /**
     * คลังคอลัมน์ทั้งหมด (master registry) — key => [label, num, suffix?]
     */
    private function colRegistry(): array
    {
        return [
            'code'              => ['label' => 'รหัสสินค้า',            'num' => false],
            'name'              => ['label' => 'ชื่อสินค้า',            'num' => false],
            'delivery_qty'      => ['label' => 'น้ำหนักต่อครั้ง (กก)',     'num' => false],
            'resin_price'       => ['label' => 'ราคาเม็ดพลาสติก',       'num' => true],
            'process_fee'       => ['label' => 'ค่าผลิตและค่าแม่สี',        'num' => true],
            'pigment_price'     => ['label' => 'ค่าแม่สี',                 'num' => true],
            'loss_pct'          => ['label' => '% สูญเสีย',             'num' => true, 'suffix' => '%'],
            // ── ค่าผลิต/ค่าแม่สี แบบปรับราคา (ปัจจุบัน | ใหม่) ── กล่องเน้นเฉพาะกลุ่มนี้
            // 13/11/2569 เปลี่ยนชื่อ (ไทย) ตามที่ผู้ใช้สั่ง — ชื่อเดิมดู LABEL_RENAMES
            'cur_process_fee'   => ['label' => 'ราคาปัจจุบัน',     'num' => true],
            'cur_pigment_price' => ['label' => 'ค่าแม่สี',       'num' => true],
            'new_process_fee'   => ['label' => 'ค่าผลิต',        'num' => true],
            'new_pigment_price' => ['label' => 'ราคาใหม่',          'num' => true],
            // ── ราคา (ส่วนราคา แยกต่างหาก) — ปัจจุบัน/ใหม่ ──
            'price_kg'          => ['label' => 'ราคา (บาท/กก) ปัจจุบัน',  'num' => true],
            'new_price'         => ['label' => 'ราคา (บาท/กก) ใหม่',     'num' => true],
            'price_vat'         => ['label' => 'รวม VAT (บาท/กก)',      'num' => true],
            'remark'            => ['label' => 'หมายเหตุ',             'num' => false],
        ];
    }

    /**
     * ชื่อกำกับของแต่ละรูปแบบตาราง (ให้ผู้ใช้เลือกใน dropdown)
     * 1.x = ใบเสนอราคา, 2.x = ใบขอปรับราคา (มีคอลัมน์ ปัจจุบัน/ใหม่)
     */
    private function formatLabels(): array
    {
        return [
            '1.1' => 'ราคาต่อ กก. (ตามน้ำหนักส่ง)',
            '1.2' => 'เม็ดพลาสติก + ค่าผลิตและค่าแม่สี',
            '1.3' => 'ค่าผลิต + ค่าแม่สี (แยกกัน)',
            '1.4' => 'เม็ดพลาสติก + ค่าผลิตฯ + % สูญเสีย',
            '2.1' => 'ราคา ปัจจุบัน/ใหม่',
            '2.2' => 'ค่าผลิตและค่าแม่สี ปัจจุบัน/ใหม่',
            '2.3' => 'ค่าผลิต+ค่าแม่สี ปัจจุบัน/ใหม่ (แยกกัน)',   // เปลี่ยนชื่อ 08/12/2569 ตามที่ผู้ใช้สั่ง
        ];
    }

    /**
     * Preset คอลัมน์ของ 7 รูปแบบ (+ '' = อัตโนมัติ/ทั่วไป)
     * ใช้เป็น "จุดเริ่มต้น" — ผู้ใช้ปรับ (เพิ่ม/ลบ/สลับ/แก้ชื่อ) เองต่อใบได้
     */
    private function presets(): array
    {
        $c = fn ($k, $l) => ['key' => $k, 'label' => $l];
        return [
            ''    => [$c('code','รหัสสินค้า'), $c('name','ชื่อสินค้า'), $c('price_kg','ราคา (บาท/กก)'), $c('price_vat','ราคารวมภาษี')],
            '1.1' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('price_kg','ราคา (บาท/กก)'), $c('price_vat','รวม Vat (บาท/กก)'), $c('remark','หมายเหตุ')],
            '2.1' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('price_kg','ราคา (บาท/กก) ปัจจุบัน'), $c('new_price','ราคา (บาท/กก) ใหม่'), $c('price_vat','รวม Vat ใหม่'), $c('remark','หมายเหตุ')],
            '1.2' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('resin_price','ราคาเม็ดพลาสติก'), $c('process_fee','ค่าผลิตและค่าแม่สี'), $c('price_kg','ราคา (บาท/กก)'), $c('price_vat','รวม Vat (บาท/กก)')],
            // 2.2 ตามแบบฟอร์มลูกค้า: มีแค่ ค่าผลิตและค่าสี ปัจจุบัน|ใหม่ — ไม่มีเม็ดพลาสติก/ราคา/VAT
            '2.2' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('cur_process_fee','ค่าผลิตและค่าสี ปัจจุบัน'), $c('new_process_fee','ค่าผลิตและค่าสี ใหม่')],
            '1.3' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('process_fee','ค่าผลิต'), $c('pigment_price','ค่าแม่สี'), $c('price_kg','ราคา (บาท/กก)'), $c('price_vat','รวม Vat (บาท/กก)')],
            // 2.3 ตามแบบฟอร์มลูกค้า: ปิดท้ายด้วย "รวมราคา" ของฝั่งใหม่ (= ค่าผลิตใหม่ + ค่าแม่สีใหม่) — ไม่มีคอลัมน์ VAT
            '2.3' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('cur_process_fee','ราคาปัจจุบัน'), $c('cur_pigment_price','ค่าแม่สี'), $c('new_process_fee','ค่าผลิต'), $c('new_pigment_price','ราคาใหม่'), $c('price_kg','รวม (บาท/กก)')],
            '1.4' => [$c('code','สินค้า'), $c('name','รายละเอียด'), $c('delivery_qty','น้ำหนักต่อครั้ง (กก)'), $c('resin_price','ราคาเม็ดพลาสติก'), $c('process_fee','ค่าผลิตและค่าแม่สี'), $c('loss_pct','% สูญเสีย'), $c('price_kg','ราคา (บาท/กก)'), $c('price_vat','รวม Vat (บาท/กก)')],
        ];
    }

    /**
     * คอลัมน์ที่จะแสดงจริงของใบนี้ — ใช้ col_config ที่ผู้ใช้บันทึกไว้ก่อน
     * ถ้าไม่มี → ใช้ preset ตามรูปแบบที่ derive ได้
     */
    private function resolveColConfig($header): array
    {
        $reg = $this->colRegistry();
        if (!empty($header->col_config)) {
            $decoded = json_decode($header->col_config, true);
            if (is_array($decoded) && $decoded) {
                $out = [];
                foreach ($decoded as $c) {
                    if (empty($c['key']) || !isset($reg[$c['key']])) continue;
                    $label = $c['label'] ?? $reg[$c['key']]['label'];
                    // ใบเก่าที่บันทึกชื่อหัวคอลัมน์แบบเดิมไว้ → แสดงเป็นชื่อใหม่ (13/11/2569)
                    $label = self::LABEL_RENAMES[trim($label)] ?? $label;
                    $out[] = [
                        'key'      => $c['key'],
                        'label'    => $label,
                        'label_en' => $this->labelEn($c['key'], $label),
                    ];
                }
                if ($out) return $this->ensureCodeCol($out);
            }
        }
        $presets = $this->presets();
        $cols = $presets[$this->resolveFormat($header)] ?? $presets[''];
        // แนบ label_en ให้ preset ด้วย (กันกรณีใบเก่าที่ไม่มี col_config)
        return $this->ensureCodeCol(array_map(fn ($c) => $c + ['label_en' => $this->labelEn($c['key'], $c['label'])], $cols));
    }

    /**
     * คอลัมน์ "สินค้า" (code) ต้องมีทุกรูปแบบเสมอ — แม้ไม่มีข้อมูล (07/12/2569 ตามที่ผู้ใช้สั่ง)
     * ใบเก่าที่ไม่ได้ติ๊ก "แสดงรหัสสินค้าใน PDF" (col_config ไม่มี code) → เติมกลับเป็นคอลัมน์แรก
     */
    private function ensureCodeCol(array $cols): array
    {
        foreach ($cols as $c) {
            if (($c['key'] ?? null) === 'code') {
                return $cols;
            }
        }
        array_unshift($cols, ['key' => 'code', 'label' => 'สินค้า', 'label_en' => $this->labelEn('code', 'สินค้า')]);
        return $cols;
    }

    /**
     * ตัดคอลัมน์ที่ "ไม่มีการกรอก" ออกจากตารางรายการ — ใช้เฉพาะตอนพิมพ์
     *
     * คอลัมน์ไหนที่ทุกแถวว่างหมด (null / ช่องว่าง) → ไม่ต้องพิมพ์ออกมา
     * แม้ผู้ใช้จะเลือกรูปแบบตาราง (preset 1.1–2.3) ที่มีคอลัมน์นั้นอยู่ก็ตาม
     *
     * หมายเหตุ: ไม่แตะ col_config ที่บันทึกใน DB — ฟอร์มแก้ไขยังต้องใช้ชุดคอลัมน์เต็ม
     * เพื่อเดารูปแบบตารางและให้ผู้ใช้กรอกช่องที่ยังว่างเพิ่มได้
     *
     * @param array $colConfig  คอลัมน์ที่ตั้งไว้ของใบนี้
     * @param iterable $items   รายการสินค้า (แต่ละตัวมี ->cells)
     */
    /**
     * ลูกค้าต่างประเทศ = รหัสลูกค้าขึ้นต้นด้วย E (เช่น E1019) — 14/12/2569 ตามที่ผู้ใช้สั่ง
     * ใบเสนอราคาของลูกค้ากลุ่มนี้ใช้สกุลเงิน USD และไม่มี VAT
     */
    public static function isUsdCustomer($custid): bool
    {
        return strtoupper(substr(trim((string) $custid), 0, 1)) === 'E';
    }

    /**
     * ปรับคอลัมน์ตอนพิมพ์ตามสกุลเงินของลูกค้า (14/12/2569)
     * ลูกค้า E: ตัดคอลัมน์ "รวม Vat" (price_vat) ออก + หัวคอลัมน์ บาท/THB → USD
     * ลูกค้าอื่น: คืนค่าเดิม · ไม่แตะ col_config ใน DB
     */
    private function currencyColConfig(array $colConfig, $custid): array
    {
        if (!self::isUsdCustomer($custid)) {
            return $colConfig;
        }
        $out = [];
        foreach ($colConfig as $c) {
            if (($c['key'] ?? null) === 'price_vat') {
                continue;
            }
            foreach (['label', 'label_en'] as $f) {
                if (isset($c[$f])) {
                    $c[$f] = str_replace(['บาท', 'THB'], 'USD', $c[$f]);
                }
            }
            $out[] = $c;
        }
        return $out ?: $colConfig;
    }

    private function pruneEmptyCols(array $colConfig, $items): array
    {
        $out = [];
        foreach ($colConfig as $c) {
            $k = $c['key'] ?? null;
            if ($k === null) {
                continue;
            }
            // คอลัมน์สินค้าคงไว้เสมอแม้ทุกแถวว่าง (07/12/2569 ตามที่ผู้ใช้สั่ง)
            if ($k === 'code') {
                $out[] = $c;
                continue;
            }
            foreach ($items as $it) {
                $v = $it->cells[$k] ?? null;
                if ($v !== null && trim((string) $v) !== '') {
                    $out[] = $c;
                    continue 2;   // คอลัมน์นี้มีคนกรอกแล้ว → เก็บไว้ ไปดูคอลัมน์ถัดไป
                }
            }
        }

        // ตัดจนไม่เหลือเลย (เช่น ใบที่ยังไม่มีรายการ) → คืนชุดเดิม กันตารางหัวหายทั้งแถว
        return $out ?: $colConfig;
    }

    /**
     * แปลชื่อหัวคอลัมน์ ไทย → อังกฤษ สำหรับใบเสนอราคาภาษาอังกฤษ (remark_lang = 'en')
     *
     * แปลตาม "ข้อความ label ไทย" เป็นหลัก เพราะคีย์เดียวกันสื่อความต่างกันตามรูปแบบตาราง
     * (เช่น process_fee = "ค่าผลิต" หรือ "ค่าผลิตและค่าแม่สี") — ถ้าไม่พบใน map
     * จึง fallback เป็นคำแปลตามคีย์ และสุดท้าย fallback เป็น label ไทยเดิม
     */
    private function labelEn(string $key, string $thaiLabel): string
    {
        // แปลตามข้อความ label ไทย (ครอบคลุมทุก preset)
        $byLabel = [
            'รหัสสินค้า'                 => 'Product',
            'สินค้า'                     => 'Product',
            'ชื่อสินค้า'                  => 'Description',
            'รายละเอียด'                 => 'Description',
            'น้ำหนักส่งครั้งละ (กก)'      => 'Delivery Quantity (kg)',
            'น้ำหนักต่อครั้ง (กก)'        => 'Delivery Quantity (kg)',
            'รวม (บาท/กก)'              => 'New Total Price (THB/kg)',
            'ราคาเม็ดพลาสติก'            => 'Resin Price',
            'ค่าผลิตและค่าแม่สี'          => 'Process&Pigment Fee',
            'ค่าผลิต'                    => 'Process Fee',
            'ค่าแม่สี'                   => 'Pigment Price',
            '% สูญเสีย'                  => '% Loss',
            'ราคา (บาท/กก)'              => 'Price (THB/kg)',
            // ── คู่ ปัจจุบัน/ใหม่ — ภาษาอังกฤษวาง Current / New ไว้ "ข้างหน้า" ──
            'ราคา (บาท/กก) ปัจจุบัน'      => 'Current Price (THB/kg)',
            'ราคา (บาท/กก) ใหม่'         => 'New Price (THB/kg)',
            'รวม Vat (บาท/กก)'          => 'Incld VAT (THB/Kg)',
            'รวม Vat ใหม่'              => 'New Incld VAT (THB/Kg)',
            'ราคารวมภาษี'                => 'Incld VAT (THB/Kg)',
            'ค่าผลิตฯ ปัจจุบัน'           => 'Current Process&Pigment Fee',
            'ค่าผลิตฯ ใหม่'              => 'New Process&Pigment Fee',
            'ค่าผลิตและค่าสี ปัจจุบัน'      => 'Current Process&Pigment Fee',
            'ค่าผลิตและค่าสี ใหม่'         => 'New Process&Pigment Fee',
            'รวมราคา (บาท/กก) ใหม่'       => 'New Total Price (THB/kg)',
            'ค่าผลิต ปัจจุบัน'            => 'Current Process Fee',
            'ค่าผลิต ใหม่'               => 'New Process Fee',
            'ค่าแม่สี ปัจจุบัน'            => 'Current Pigment Price',
            'ค่าแม่สี ใหม่'               => 'New Pigment Price',
            'หมายเหตุ'                   => 'Remarks',
        ];

        // fallback ตามคีย์ (กรณี label ถูกผู้ใช้แก้จนไม่ตรง map ด้านบน)
        $byKey = [
            'code'              => 'Product',
            'name'              => 'Description',
            'delivery_qty'      => 'Delivery Quantity (kg)',
            'resin_price'       => 'Resin Price',
            'process_fee'       => 'Process Fee',
            'pigment_price'     => 'Pigment Price',
            'loss_pct'          => '% Loss',
            'cur_process_fee'   => 'Current Process Fee',
            'cur_pigment_price' => 'Current Pigment Price',
            'new_process_fee'   => 'New Process Fee',
            'new_pigment_price' => 'New Pigment Price',
            'price_kg'          => 'Price (THB/kg)',
            'new_price'         => 'New Price (THB/kg)',
            'price_vat'         => 'Incld VAT (THB/Kg)',
            'remark'            => 'Remarks',
        ];

        // 13/11/2569: ชื่อไทยใหม่ของคอลัมน์ ปัจจุบัน/ใหม่ ("ค่าแม่สี" / "ค่าผลิต" / "ราคาปัจจุบัน" / "ราคาใหม่")
        // ซ้ำหรือไม่ได้บอกฝั่ง → 4 คีย์นี้แปลตามคีย์ก่อน อังกฤษจึงยังเป็น Current/New … เหมือนเดิม
        if (in_array($key, ['cur_process_fee', 'cur_pigment_price', 'new_process_fee', 'new_pigment_price'], true)
            && !in_array(trim($thaiLabel), ['ค่าผลิตและค่าสี ปัจจุบัน', 'ค่าผลิตและค่าสี ใหม่'], true)) {
            return $byKey[$key];
        }

        $t = trim($thaiLabel);
        return $byLabel[$t] ?? $byKey[$key] ?? $thaiLabel;
    }

    /**
     * รวมค่าของ 1 รายการเป็น map แบน (key => value) ตาม registry
     */
    private function itemCells($it): array
    {
        $e = $it->ext ?? null;
        return [
            'code'              => $it->Qitemno,
            'name'              => $it->Qdesc,
            'delivery_qty'      => $e->delivery_qty ?? null,
            'resin_price'       => $e->resin_price ?? null,
            'process_fee'       => $e->process_fee ?? null,
            'pigment_price'     => $e->pigment_price ?? null,
            'loss_pct'          => $e->loss_pct ?? null,
            'price_kg'          => $e->price_kg  ?? $it->QPrice,
            'cur_process_fee'   => $e->cur_process_fee ?? null,
            'cur_pigment_price' => $e->cur_pigment_price ?? null,
            'new_process_fee'   => $e->new_process_fee ?? null,
            'new_pigment_price' => $e->new_pigment_price ?? null,
            'new_price'         => $e->new_price ?? null,
            'price_vat'         => $e->price_vat ?? $it->QNet,
            'remark'            => $e->remark ?? null,
        ];
    }

    /**
     * ดึง + แปลงค่าหัวใบจากฟอร์ม (เฉพาะคอลัมน์ที่มีจริง)
     */
    private function extractHeader(Request $request): array
    {
        // ช่องที่ผู้ใช้ลบจนว่าง → null (19/10/2569) — เดิม reject ค่าว่างทิ้ง ทำให้ตอน update ช่องที่ลบออก
        // ไม่ถูกเขียนทับ ค่าเดิมค้างอยู่ใน DB · ช่องที่ไม่ได้ส่งมาเลย only() ไม่คืน key จึงไม่ถูกแตะเหมือนเดิม
        // ยกเว้น remark_lang (NOT NULL) / letterhead (มี default 'WH') — ค่าว่างยังตัดทิ้ง ให้ใช้ค่าเดิม/ค่า default
        $keepWhenEmpty = ['remark_lang', 'letterhead'];
        $header = collect($request->only(self::QMAST_COLUMNS))
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)
            ->reject(fn ($v, $k) => in_array($k, $keepWhenEmpty, true) && ($v === null || $v === ''))
            ->map(fn ($v) => $v === '' ? null : $v)
            ->toArray();

        // checkbox พร้อมตัวอย่าง → 0/1
        $header['exam'] = $request->boolean('exam') ? 1 : 0;

        // EmpID เป็น int
        if (isset($header['EmpID'])) {
            $header['EmpID'] = (int) $header['EmpID'];
        }

        // แปลงวันที่ Y-m-d → datetime
        foreach (self::DATE_FIELDS as $field) {
            if (!empty($header[$field])) {
                $header[$field] = $this->parseDate($header[$field]);
            }
        }

        // หมายเหตุอื่น (เพิ่มได้ไม่จำกัด) — เก็บเป็น JSON array; ตัดบรรทัดว่างออก
        // ตั้งค่าเสมอ (แม้เป็น null) เพื่อให้ตอน update สามารถล้างหมายเหตุที่ลบออกได้
        $notes = array_values(array_filter(
            array_map(fn ($v) => trim((string) $v), (array) $request->input('other_notes', [])),
            fn ($v) => $v !== ''
        ));
        $header['other_notes'] = $notes ? json_encode($notes, JSON_UNESCAPED_UNICODE) : null;

        return $header;
    }

    // ─── field ราคาแยกย่อยใน qdetail_ext (คอลัมน์แปรตามรูปแบบใบ) ───
    private const EXT_NUM_FIELDS = [
        'resin_price', 'process_fee', 'pigment_price', 'loss_pct', 'price_kg', 'price_vat',
        'cur_process_fee', 'new_process_fee', 'cur_pigment_price', 'new_pigment_price',
        'new_price',
    ];

    /**
     * คอลัมน์ที่จะแสดงใน PDF ของใบนี้ — ตัดสินจากรูปแบบตารางที่ผู้ใช้เลือกในฟอร์ม (col_format)
     *
     *  - เลือกรูปแบบ (1.1–2.3) → ใช้คอลัมน์ตาม preset นั้นตรง ๆ (คงคอลัมน์ไว้ครบแม้บางช่องยังว่าง
     *    เพราะผู้ใช้จงใจเลือกหน้าตาตารางแบบนั้น)
     *  - ไม่เลือก (ค่าเริ่มต้น) → พฤติกรรมเดิม: derive จากคอลัมน์ที่มีคนกรอกจริง
     *
     * ทั้งสองทางเคารพ checkbox "แสดงรหัสสินค้าใน PDF" เหมือนกัน
     */
    private function buildColConfig(Request $request, array $items): array
    {
        // คอลัมน์สินค้าแสดงทุกรูปแบบเสมอ (07/12/2569 ตามที่ผู้ใช้สั่ง) — เลิกใช้ checkbox "แสดงรหัสสินค้าใน PDF"
        $showCode = true;
        $format   = trim((string) $request->input('col_format', ''));
        $presets  = $this->presets();

        if ($format === '' || !isset($presets[$format])) {
            return $this->ensureCodeCol($this->deriveColConfig($items, $showCode));
        }

        $cols = $presets[$format];
        if (!$showCode) {
            $cols = array_values(array_filter($cols, fn ($c) => $c['key'] !== 'code'));
        }

        return $cols;
    }

    /**
     * คอลัมน์ที่จะแสดง = เฉพาะคอลัมน์ที่มีการกรอกอย่างน้อย 1 แถว (ตามลำดับใน registry)
     * → ช่องไหนไม่มีใครกรอกเลย ถูกตัดออกอัตโนมัติ
     *
     * $showCode = ผู้ใช้เลือกจากฟอร์มว่าจะให้ "รหัสสินค้า" ขึ้นใน PDF ไหม
     * (รหัสต้องกรอกไว้เพื่อใช้ค้นหาชื่อ/ราคา แต่บางใบไม่อยากโชว์รหัสให้ลูกค้าเห็น)
     */
    private function deriveColConfig(array $items, bool $showCode = true): array
    {
        $reg = $this->colRegistry();
        $used = [];
        foreach ($items as $it) {
            foreach ($reg as $k => $meta) {
                if (isset($used[$k])) continue;
                $v = $it[$k] ?? null;
                if ($v !== null && trim((string) $v) !== '') {
                    $used[$k] = true;
                }
            }
        }
        // ไม่ติ๊ก "แสดงรหัสสินค้าใน PDF" → ตัดคอลัมน์รหัสออก แม้จะกรอกไว้ก็ตาม
        if (!$showCode) {
            unset($used['code']);
        }
        $out = [];
        foreach ($reg as $k => $meta) {
            if (isset($used[$k])) {
                $out[] = ['key' => $k, 'label' => $meta['label']];
            }
        }
        return $out;
    }

    /**
     * บันทึกรายการสินค้า (qdetail + qdetail_ext) — Qseq เป็นเลข running ทั้งระบบ (max+1 ต่อแถว)
     * รับ items ที่ parse แล้ว (array) ; ข้ามแถวว่างเปล่า
     */
    private function saveItems(string $qno, array $items, bool $noVat = false): void
    {
        // ลูกค้าต่างประเทศ (รหัสขึ้นต้น E) = ไม่มี VAT → ไม่เก็บ "รวม Vat" (14/12/2569)
        if ($noVat) {
            foreach ($items as &$it) {
                $it['price_vat'] = null;
            }
            unset($it);
        }

        $seq = (int) DB::table('qdetail')->max('Qseq');

        $base = [];
        $ext  = [];
        foreach ($items as $it) {
            $code = trim((string) ($it['code'] ?? ''));
            $name = trim((string) ($it['name'] ?? ''));
            if ($code === '' && $name === '') {
                continue;   // แถวว่างทั้งบรรทัด → ข้าม
            }
            $seq++;

            // qdetail (ราคาหลัก): QPrice = ราคาสุดท้าย (เสนอ/ใหม่), QNet = รวมภาษี, oldprice = ราคาปัจจุบัน
            $base[] = [
                'Qno'      => $qno,
                'Qseq'     => $seq,
                'Qitemno'  => $code !== '' ? $code : null,
                'Qdesc'    => $name !== '' ? $name : null,
                'oldprice' => $this->num($it['price_kg'] ?? null),                      // ราคาปัจจุบัน
                'QPrice'   => $this->num($it['new_price'] ?? ($it['price_kg'] ?? null)), // ราคาใหม่ (ไม่มี = ปัจจุบัน)
                'QNet'     => $this->num($it['price_vat'] ?? null),
            ];

            // qdetail_ext (ราคาแยกย่อย): เก็บเฉพาะถ้ามี field แยกย่อยอย่างน้อย 1
            $extRow = ['Qno' => $qno, 'Qseq' => $seq];
            $has = false;
            $dq = trim((string) ($it['delivery_qty'] ?? ''));
            $rm = trim((string) ($it['remark'] ?? ''));
            if ($dq !== '') { $extRow['delivery_qty'] = $dq; $has = true; }
            if ($rm !== '') { $extRow['remark'] = $rm; $has = true; }
            foreach (self::EXT_NUM_FIELDS as $f) {
                $v = $this->num($it[$f] ?? null);
                if ($v !== null) { $extRow[$f] = $v; $has = true; }
            }
            if ($has) {
                $ext[] = $extRow;
            }
        }

        if ($base) DB::table('qdetail')->insert($base);

        if ($ext) {
            // insert หลายแถวในคำสั่งเดียว → ทุกแถวต้องมีคอลัมน์ชุดเดียวกัน
            // (Laravel ยึดคอลัมน์จากแถวแรก ถ้าแถวอื่นมี key ไม่ครบ จะได้ SQL ที่จำนวนค่าไม่ตรงคอลัมน์)
            // $extRow ด้านบนใส่เฉพาะ key ที่มีค่า → เติมช่องที่ขาดเป็น null ให้ครบก่อน
            $template = array_fill_keys(
                array_merge(['Qno', 'Qseq', 'delivery_qty', 'remark'], self::EXT_NUM_FIELDS),
                null
            );
            $ext = array_map(fn ($row) => array_merge($template, $row), $ext);

            DB::table('qdetail_ext')->insert($ext);
        }
    }

    /**
     * แปลง payload รายการ — รับ items_json (คอลัมน์แปรตามรูปแบบ) เป็นหลัก
     * fallback: array แยก field แบบเดิม (item_code[] ...)
     */
    private function parseItemsPayload(Request $request): array
    {
        if ($request->filled('items_json')) {
            $decoded = json_decode($request->items_json, true);
            return is_array($decoded) ? $decoded : [];
        }
        // fallback รูปแบบเดิม
        $codes = (array) $request->input('item_code', []);
        $names = (array) $request->input('item_name', []);
        $olds  = (array) $request->input('item_old_price', []);
        $news  = (array) $request->input('item_new_price', []);
        $tots  = (array) $request->input('item_total_price', []);
        $out = [];
        foreach ($names as $i => $nm) {
            $out[] = [
                'code' => $codes[$i] ?? '', 'name' => $nm,
                'oldprice' => $olds[$i] ?? null, 'price_kg' => $news[$i] ?? null, 'price_vat' => $tots[$i] ?? null,
            ];
        }
        return $out;
    }

    private function num($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        return (float) str_replace(',', '', (string) $v);
    }

    private function parseDate(?string $input): ?string
    {
        if (empty($input)) return null;
        try { return Carbon::createFromFormat('Y-m-d', $input)->format('Y-m-d'); } catch (\Exception $e) {}
        try { return Carbon::createFromFormat('d/m/Y', $input)->format('Y-m-d'); } catch (\Exception $e) {}
        try { return Carbon::parse($input)->format('Y-m-d'); } catch (\Exception $e) {}
        return null;
    }

    private function applyFilters($query, Request $request): void
    {
        if (@$request->search) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('qmast.Qno', 'LIKE', "%{$s}%")
                  ->orWhere('qmast.Custid', 'LIKE', "%{$s}%")
                  ->orWhere('c.name', 'LIKE', "%{$s}%");
            });
        }
        if (@$request->product_type) {
            $query->where('qmast.PDtype', $request->product_type);
        }
        if (@$request->date_from) {
            $d = $this->parseDate($request->date_from);
            if ($d) $query->whereDate('qmast.Qdate', '>=', $d);
        }
        if (@$request->date_to) {
            $d = $this->parseDate($request->date_to);
            if ($d) $query->whereDate('qmast.Qdate', '<=', $d);
        }
    }
}
