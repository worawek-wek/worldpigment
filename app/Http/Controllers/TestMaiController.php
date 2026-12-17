<?php

namespace App\Http\Controllers;

use App\Models\Emp;
use App\Models\TestMai;
use App\Models\TestMaiHistory;
use App\Services\AccessControl;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;

/**
 * TestMai (master) — ตาราง `access_testmai` (ใบเทส) — เมนู Settings (15/12/2569 ตามที่ผู้ใช้สั่ง)
 *
 * โครงมิเรอร์จาก PdPriceController (DataTables serverSide + modal ฟอร์ม)
 * ตารางมี `id` จึงใช้ id ชี้แถว · TestNo ห้ามซ้ำ (กันที่แอป — ตารางไม่มี unique index)
 *
 * ⚠ จอ Test Price ในหน้ากำหนดราคา อ่าน SPdCode + TNet ของตารางนี้คิดราคา 1/2/3
 *   แก้/ลบ = ผลบนจอนั้นเปลี่ยนทันที
 */
class TestMaiController extends Controller
{
    /** ช่องข้อความ => ความยาวสูงสุด (ตาม schema) */
    private const TEXT_FIELDS = [
        'TestNo'  => 20,
        'Lotno'   => 15,
        'TDecs'   => 60,
        'SPdCode' => 2,
        'CCode'   => 6,
        'CName'   => 25,
        'Resin'   => 60,
        'SCode'   => 2,
        'Matcher' => 20,
        'CResin'  => 50,
        'Othe'    => 40,
    ];

    /** ช่องตัวเลข decimal(19,4) — ใช้ js-comma */
    private const NUM_FIELDS = ['TQty', 'TNet', 'PRICE1'];

    /** ช่องวันที่ (datetime — เก็บเฉพาะวันที่ เวลา 00:00:00) */
    private const DATE_FIELDS = ['Tdate', 'AppDate'];

    public function index()
    {
        return view('testmai.index', [
            'total' => TestMai::count(),
        ]);
    }

    public function datatable()
    {
        $items = TestMai::select(['id', 'TestNo', 'Tdate', 'Lotno', 'TDecs', 'SPdCode', 'CCode', 'CName', 'TNet', 'App'])
            ->when(trim((string) request('search')), function ($q, $search) {
                $q->where(function ($w) use ($search) {
                    foreach (['TestNo', 'Lotno', 'TDecs', 'CCode', 'CName', 'Resin', 'Matcher'] as $col) {
                        $w->orWhere($col, 'like', "%{$search}%");
                    }
                });
            })
            // ลำดับเริ่มต้น = วันที่ใหม่ → เก่า (เติมเฉพาะตอนผู้ใช้ยังไม่คลิก sort คอลัมน์อื่น)
            ->when(empty(request('order')), function ($q) {
                $q->orderBy('Tdate', 'desc')->orderBy('id', 'desc');
            });

        return DataTables::of($items)
            ->editColumn('Tdate', function ($i) {
                return $i->Tdate ? Carbon::parse($i->Tdate)->format('d/m/Y') : '-';
            })
            ->editColumn('TNet', function ($i) {
                return $i->TNet === null ? '-' : $this->money($i->TNet);
            })
            ->editColumn('App', function ($i) {
                return (string) $i->App === '1'
                    ? '<span class="badge bg-label-success">อนุมัติ</span>'
                    : '<span class="text-muted">-</span>';
            })
            ->addColumn('btnaction', function ($item) {
                return '<div class="d-flex justify-content-center gap-1">
                            <button type="button" class="btn btn-sm btn-icon btn-info waves-effect btn_history" data-id="'.$item->id.'" data-code="'.e($item->TestNo).'" title="ประวัติการแก้ไข">
                                <i class="ti ti-history ti-sm"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-icon btn-warning btn_edit" data-id="'.$item->id.'" title="แก้ไข">
                                <i class="ti ti-pencil ti-sm"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-icon btn-danger btn_delete" data-id="'.$item->id.'" data-code="'.e($item->TestNo).'" title="ลบ">
                                <i class="ti ti-trash ti-sm"></i>
                            </button>
                        </div>';
            })
            ->rawColumns(['App', 'btnaction'])
            ->make(true);
    }

    public function edit()
    {
        $id   = (int) request('id');
        $item = $id > 0 ? TestMai::find($id) : null;

        return response()->json([
            'status' => 200,
            'data'   => view('testmai.testmai-form', ['item' => $item])->render(),
        ]);
    }

    public function store(Request $request)
    {
        // ช่องตัวเลขใช้ js-comma — ถอดคอมมาก่อน validate
        $merge = [];
        foreach (self::TEXT_FIELDS as $f => $len) {
            $merge[$f] = trim((string) $request->input($f));
        }
        foreach (self::NUM_FIELDS as $f) {
            $merge[$f] = str_replace(',', '', trim((string) $request->input($f)));
        }
        $request->merge($merge);

        $rules = ['TestNo' => 'required|string|max:20'];
        foreach (self::TEXT_FIELDS as $f => $len) {
            if ($f !== 'TestNo') {
                $rules[$f] = 'nullable|string|max:'.$len;
            }
        }
        foreach (self::NUM_FIELDS as $f) {
            $rules[$f] = 'nullable|numeric|max:999999999999999|min:-999999999999999';
        }

        $validator = Validator::make($request->all(), $rules, [
            'TestNo.required' => 'กรุณากรอก Test No.',
            'max'             => ':attribute ยาวเกินกำหนด',
            'numeric'         => ':attribute ต้องเป็นตัวเลข',
        ], array_combine(array_keys($rules), array_keys($rules))); // ใช้ชื่อคอลัมน์ตรง ๆ เป็นชื่อช่องในข้อความ

        if ($validator->fails()) {
            return response()->json(['status' => 422, 'message' => $validator->errors()->first()]);
        }

        // วันที่ (ฟอร์มส่ง Y-m-d — รับ d/m/Y ด้วย) — ผิดรูปแบบ = 422
        $dates = [];
        foreach (self::DATE_FIELDS as $f) {
            $raw = trim((string) $request->input($f));
            if ($raw === '') {
                $dates[$f] = null;
                continue;
            }
            $d = $this->parseDate($raw);
            if ($d === null) {
                return response()->json(['status' => 422, 'message' => 'รูปแบบวันที่ไม่ถูกต้อง ('.$f.')']);
            }
            $dates[$f] = $d.' 00:00:00';
        }

        $id     = (int) $request->input('id');
        $testno = $request->input('TestNo');

        // TestNo ห้ามซ้ำ (ไม่นับแถวตัวเองตอนแก้ไข)
        $dup = TestMai::where('TestNo', $testno)->when($id > 0, fn ($q) => $q->where('id', '<>', $id))->exists();
        if ($dup) {
            return response()->json(['status' => 422, 'message' => 'Test No. '.$testno.' มีอยู่แล้ว']);
        }

        $data = [];
        foreach (self::TEXT_FIELDS as $f => $len) {
            $v        = $request->input($f);
            $data[$f] = $v === '' ? null : $v;
        }
        foreach (self::NUM_FIELDS as $f) {
            $v        = $request->input($f);
            $data[$f] = $v === '' ? null : round((float) $v, 4);
        }
        $data += $dates;
        // ธง '0'/'1' — ไม่ติ๊ก = '0' (ตามข้อมูลเดิมจาก Access)
        $data['App'] = $request->boolean('App') ? '1' : '0';
        foreach (array_keys(TestMai::FLAGS) as $f) {
            $data[$f] = $request->boolean($f) ? '1' : '0';
        }

        // access_testmai + tb_testmai_history — เขียนคู่กันในทรานแซกชันเดียว
        if ($id > 0) {
            $item = TestMai::find($id);
            if (!$item) {
                return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการแก้ไข']);
            }
            DB::transaction(function () use ($item, $data) {
                $before = $this->snapshot($item->getAttributes());
                $item->forceFill($data)->save();
                $this->logHistory('update', $item->id, $before, $this->snapshot($item->fresh()->getAttributes()));
            });
        } else {
            DB::transaction(function () use ($data) {
                $item = TestMai::create($data);
                $this->logHistory('create', $item->id, null, $this->snapshot($item->fresh()->getAttributes()));
            });
        }

        return response()->json([
            'status'  => 200,
            'message' => $id > 0 ? 'แก้ไขข้อมูลสำเร็จ' : 'เพิ่มข้อมูลสำเร็จ',
        ]);
    }

    public function destroy(Request $request)
    {
        $item = TestMai::find((int) $request->input('id'));

        if (!$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการลบ']);
        }

        DB::transaction(function () use ($item) {
            $this->logHistory('delete', $item->id, $this->snapshot($item->getAttributes()), null);
            $item->delete();
        });

        return response()->json(['status' => 200, 'message' => 'ลบข้อมูลสำเร็จ']);
    }

    // ─────────── นำเข้าไฟล์ (15/12/2569 ตามที่ผู้ใช้สั่ง) ───────────
    //
    // แบบเดียวกับเมนูราคาทุน: importPreview (อ่านไฟล์ + สรุป — ยังไม่เขียน DB) → importConfirm
    // · คีย์ = TestNo · เพิ่มใบที่ยังไม่มี · แก้เฉพาะช่องที่ค่าต่าง · **ไม่ลบใบที่ไม่มีในไฟล์**
    // · รับ dump SQL จากโปรแกรมเดิม (INSERT INTO `testmai` VALUES (...) 25 ค่า) —
    //   ลำดับคอลัมน์อ่านจากรายชื่อคอลัมน์ใน INSERT ก่อน → CREATE TABLE ในไฟล์ → ลำดับมาตรฐาน
    //   DROP/CREATE ในไฟล์ไม่ถูกรัน
    // · ไฟล์ลูกค้าเป็น CP874 — ฝั่งจอถอดรหัสเป็นข้อความ (UTF-8 ไม่ผ่าน = windows-874) ก่อนส่ง

    private const IMPORT_SHOW_LIMIT = 300;

    private const IMPORT_DIR = 'testmai-import';

    /** ลำดับคอลัมน์ของตาราง testmai ในโปรแกรมเดิม */
    private const FILE_COLUMNS = [
        'TestNo', 'Tdate', 'Lotno', 'TDecs', 'SPdCode', 'CCode', 'CName', 'TQty', 'Resin', 'SCode',
        'TNet', 'App', 'AppDate', 'Matcher', 'CResin', 'PRICE1',
        'EN71', 'AP89', 'EU94', 'JHOSPA', 'EU2002', 'ROH52', 'MAT10', 'NA', 'Othe',
    ];

    public function importPreview(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $content  = (string) $request->input('content', '');
        $fileName = mb_substr(trim((string) $request->input('file_name', 'ไฟล์')), 0, 100);

        if (trim($content) === '') {
            return response()->json(['status' => 422, 'message' => 'ไฟล์ว่าง หรืออ่านไฟล์ไม่ได้']);
        }

        $parsed = $this->parseImportSql($content);
        if (!$parsed['rows']) {
            return response()->json([
                'status'  => 422,
                'message' => $parsed['fatal']
                    ?? (!empty($parsed['errors'])
                        // มีแถวแต่ใช้ไม่ได้ทั้งหมด — บอกเหตุผลของแถวแรก แทนข้อความกว้าง ๆ (17/12/2569)
                        ? 'อ่านได้ '.$parsed['count'].' แถว แต่ใช้ไม่ได้ทั้งหมด — แถวที่ '.$parsed['errors'][0][0].': '.$parsed['errors'][0][2]
                        : 'ไม่พบข้อมูลใบเทสในไฟล์ — รองรับไฟล์ .sql (INSERT INTO testmai VALUES …)'),
            ]);
        }

        // ค่าปัจจุบันในระบบ (TestNo ซ้ำในตาราง = ใช้แถว id น้อยสุด)
        $db = [];
        foreach (TestMai::orderBy('id')->get() as $r) {
            $key = trim((string) $r->TestNo);
            if ($key !== '' && !isset($db[$key])) {
                $db[$key] = $r;
            }
        }

        $add = $update = [];
        $same = 0;
        foreach ($parsed['rows'] as $testno => $data) {
            if (!isset($db[$testno])) {
                $add[] = $data;
                continue;
            }
            $cur     = $this->normalizeRow($db[$testno]->getAttributes());
            $changed = [];
            foreach ($data as $col => $val) {
                if ($col !== 'TestNo' && ($cur[$col] ?? null) !== $val) {
                    $changed[$col] = ['old' => $cur[$col] ?? null, 'new' => $val];
                }
            }
            if ($changed) {
                $update[] = ['testno' => $testno, 'changed' => $changed];
            } else {
                $same++;
            }
        }
        $notInFile = count(array_diff_key($db, $parsed['rows']));

        $this->cleanupImportFiles();
        $token = bin2hex(random_bytes(16));
        \Storage::put(self::IMPORT_DIR.'/'.$token.'.json', json_encode([
            'account'   => $this->accountKey(),
            'file_name' => $fileName,
            'add'       => $add,
            'update'    => $update,
        ]));

        return response()->json([
            'status'  => 200,
            'token'   => $token,
            'changes' => count($add) + count($update),
            'html'    => view('testmai.import-summary', [
                'fileName'  => $fileName,
                'fileRows'  => $parsed['count'],
                'valid'     => count($parsed['rows']),
                'dupInFile' => $parsed['dup'],
                'skipped'   => $parsed['skipped'] ?? [],
                'add'       => $add,
                'update'    => $update,
                'same'      => $same,
                'notInFile' => $notInFile,
                'errors'    => $parsed['errors'],
                'limit'     => self::IMPORT_SHOW_LIMIT,
            ])->render(),
        ]);
    }

    public function importConfirm(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $token = (string) $request->input('token');
        $path  = self::IMPORT_DIR.'/'.$token.'.json';
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !\Storage::exists($path)) {
            return response()->json(['status' => 422, 'message' => 'ไม่พบผลสรุปที่รอยืนยัน (อาจหมดอายุ) — กรุณาเลือกไฟล์ใหม่']);
        }

        $data = json_decode(\Storage::get($path), true) ?: [];
        if (($data['account'] ?? null) !== $this->accountKey()) {
            return response()->json(['status' => 403, 'message' => 'ผลสรุปนี้ไม่ใช่ของบัญชีที่ล็อกอินอยู่']);
        }

        // ⚠ DB อยู่บน server ภายนอก (ทุก query ~10ms) — เดิมยิง select/update/insert ประวัติทีละใบ
        //   ~4,000 ครั้ง เกิน max_execution_time 30 วิ (15/12/2569) ⇒ โหลดค่าปัจจุบันครั้งเดียว + ประวัติ insert เป็นชุด
        @set_time_limit(300);

        $added = $updated = 0;
        $note  = ' (นำเข้าไฟล์ '.($data['file_name'] ?? '').')';

        DB::transaction(function () use ($data, $note, &$added, &$updated) {
            // ค่าปัจจุบัน ณ ตอนยืนยัน — 1 query ต่อ 500 TestNo (มีคนแก้ระหว่างดูสรุป = ใช้ค่าล่าสุด)
            $codes = array_merge(array_column($data['add'] ?? [], 'TestNo'), array_column($data['update'] ?? [], 'testno'));
            $cur   = [];
            foreach (array_chunk(array_unique($codes), 500) as $chunk) {
                foreach (TestMai::whereIn('TestNo', $chunk)->orderBy('id')->get() as $r) {
                    $cur[trim((string) $r->TestNo)] ??= $r;   // TestNo ซ้ำในตาราง = แถว id น้อยสุด
                }
            }

            $hist = $upserts = [];

            // แก้ 1 ใบ — เก็บแถวเต็ม (ค่าปัจจุบัน + ช่องที่ต่าง) ไว้ upsert เป็นชุดทีหลัง
            $apply = function (TestMai $item, array $values) use ($note, &$updated, &$hist, &$upserts) {
                $before = $this->snapshot($item->getAttributes());
                $diff   = array_filter($values, fn ($v, $col) => ($before[$col] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
                if (!$diff) {
                    return;
                }
                $upserts[] = ['id' => $item->id] + array_merge($before, $diff);
                $hist[]    = $this->historyRow('update', $item->id, $before, array_merge($before, $diff), $note);
                $updated++;
            };

            // ใบที่จะเพิ่ม — ถ้ามีคนเพิ่ม TestNo เดียวกันระหว่างดูสรุป ให้แก้แทน
            $insert = [];
            foreach ($data['add'] ?? [] as $row) {
                if (isset($cur[$row['TestNo']])) {
                    $apply($cur[$row['TestNo']], $row);
                } else {
                    $insert[$row['TestNo']] = $row;
                }
            }
            foreach (array_chunk($insert, 300, true) as $chunk) {
                TestMai::insert(array_values($chunk));
                foreach (TestMai::whereIn('TestNo', array_keys($chunk))->get() as $r) {
                    $hist[] = $this->historyRow('create', $r->id, null, $this->snapshot($r->getAttributes()), $note);
                }
                $added += count($chunk);
            }

            foreach ($data['update'] ?? [] as $u) {
                if (isset($cur[$u['testno']])) {
                    $apply($cur[$u['testno']], array_map(fn ($c) => $c['new'], $u['changed']));
                }
            }

            // แก้เป็นชุด: INSERT … ON DUPLICATE KEY UPDATE ด้วย id (แถวมีอยู่แล้วทุกแถว ⇒ เป็นการ update ล้วน)
            foreach (array_chunk($upserts, 300) as $chunk) {
                TestMai::upsert($chunk, ['id'], array_values(array_diff(array_keys($chunk[0]), ['id'])));
            }

            // ประวัติ insert เป็นชุด (insert ไม่ผ่าน cast ⇒ encode JSON เอง)
            $hist = array_map(fn ($h) => ['changes' => json_encode($h['changes'], JSON_UNESCAPED_UNICODE)] + $h, array_filter($hist));
            foreach (array_chunk($hist, 300) as $chunk) {
                TestMaiHistory::insert($chunk);
            }
        });
        \Storage::delete($path);

        return response()->json([
            'status'  => 200,
            'message' => 'นำเข้าสำเร็จ — เพิ่ม '.number_format($added).' ใบ · แก้ไข '.number_format($updated).' ใบ',
        ]);
    }

    /**
     * อ่าน dump SQL → ['rows' => [TestNo => ค่าที่ normalize แล้ว], 'count', 'dup', 'errors' => [[ลำดับ, TestNo, สาเหตุ]], 'fatal']
     * ตัวแยก tuple อ่านทีละตัวอักษร (รองรับข้อความที่มี , ( ) ขึ้นบรรทัด และ \' ภายในเครื่องหมายคำพูด)
     */
    private function parseImportSql(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

        $rows = $errors = [];
        $count = $dup = 0;

        if (stripos($content, 'INSERT INTO') === false) {
            return ['rows' => [], 'count' => 0, 'dup' => 0, 'errors' => [], 'fatal' => 'ไฟล์ไม่มีคำสั่ง INSERT INTO — รองรับเฉพาะไฟล์ .sql จากโปรแกรมเดิม'];
        }

        // ลำดับคอลัมน์จาก CREATE TABLE ของตาราง testmai ในไฟล์ (ถ้ามี) — ตารางอื่นในไฟล์ไม่สน
        $defaultCols = self::FILE_COLUMNS;
        if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?([`"\w.]+)\s*\((.*?)\)\s*(?:TYPE\s*=|ENGINE\s*=|;)/is', $content, $cms, PREG_SET_ORDER)) {
            foreach ($cms as $cm) {
                if (!in_array(self::sqlTableName($cm[1]), self::IMPORT_TABLES, true)) {
                    continue;
                }
                preg_match_all('/^\s*`([^`]+)`/m', $cm[2], $cc);
                if (count($cc[1]) >= 2) {
                    $defaultCols = $cc[1];
                }
                break;
            }
        }

        $matched = 0;          // จำนวนคำสั่ง INSERT ของตาราง testmai
        $skipped = [];         // ตารางอื่นในไฟล์ => จำนวนแถวที่ข้าม

        $len = strlen($content);
        $pos = 0;
        while (($ins = stripos($content, 'INSERT INTO', $pos)) !== false) {
            $vp = stripos($content, 'VALUES', $ins);
            if ($vp === false) {
                break;
            }
            // ชื่อตาราง — รับเฉพาะ testmai / access_testmai (ตารางอื่นอ่านผ่านแต่ไม่ใช้)
            $head  = substr($content, $ins, $vp - $ins);
            $table = preg_match('/^INSERT\s+INTO\s+([`"\w.]+)/i', $head, $tm) ? self::sqlTableName($tm[1]) : '';
            $isOurs = in_array($table, self::IMPORT_TABLES, true);
            if ($isOurs) {
                $matched++;
            }

            // รายชื่อคอลัมน์ใน INSERT (ถ้ามี)
            $cols = $defaultCols;
            if (preg_match('/\(([^)]*)\)\s*$/', $head, $hm)) {
                $cols = array_map(fn ($c) => trim($c, " `\t\r\n"), explode(',', $hm[1]));
            }

            $i = $vp + 6;
            while ($i < $len) {
                while ($i < $len && ctype_space($content[$i])) {
                    $i++;
                }
                if ($i >= $len || $content[$i] !== '(') {
                    break;
                }
                $i++;
                $vals = [];
                while ($i < $len) {
                    while ($i < $len && ctype_space($content[$i])) {
                        $i++;
                    }
                    if ($content[$i] === "'") {
                        $i++;
                        $buf = '';
                        while ($i < $len) {
                            $ch = $content[$i];
                            if ($ch === '\\' && $i + 1 < $len) {
                                $n   = $content[$i + 1];
                                $buf .= ['n' => "\n", 'r' => "\r", 't' => "\t", '0' => "\0"][$n] ?? $n;
                                $i += 2;
                                continue;
                            }
                            if ($ch === "'") {
                                if ($i + 1 < $len && $content[$i + 1] === "'") {
                                    $buf .= "'";
                                    $i += 2;
                                    continue;
                                }
                                $i++;
                                break;
                            }
                            $buf .= $ch;
                            $i++;
                        }
                        $vals[] = $buf;
                    } else {
                        $start = $i;
                        while ($i < $len && $content[$i] !== ',' && $content[$i] !== ')') {
                            $i++;
                        }
                        $tok    = trim(substr($content, $start, $i - $start));
                        $vals[] = strtoupper($tok) === 'NULL' ? null : $tok;
                    }
                    while ($i < $len && ctype_space($content[$i])) {
                        $i++;
                    }
                    if ($i < $len && $content[$i] === ',') {
                        $i++;
                        continue;
                    }
                    if ($i < $len && $content[$i] === ')') {
                        $i++;
                        break;
                    }
                }

                if ($isOurs) {
                    $count++;
                    $this->addImportRow($cols, $vals, $count, $rows, $errors, $dup);
                } else {
                    $skipped[$table ?: '(ไม่ทราบชื่อ)'] = ($skipped[$table ?: '(ไม่ทราบชื่อ)'] ?? 0) + 1;
                }

                while ($i < $len && ctype_space($content[$i])) {
                    $i++;
                }
                if ($i < $len && $content[$i] === ',') {
                    $i++;
                    continue;
                }
                break;
            }
            $pos = $i;
        }

        if ($matched === 0) {
            $found = $skipped ? ' — ในไฟล์เป็นข้อมูลตาราง '.implode(', ', array_keys($skipped)) : '';

            return ['rows' => [], 'count' => 0, 'dup' => 0, 'errors' => [], 'skipped' => $skipped,
                'fatal' => 'ไฟล์นี้ไม่ใช่ข้อมูลตาราง testmai'.$found.' · ต้องเป็นไฟล์ที่มี INSERT INTO testmai'];
        }

        return compact('rows', 'count', 'dup', 'errors', 'skipped');
    }

    /** ชื่อตารางที่รับนำเข้า (ตัวพิมพ์เล็ก) */
    private const IMPORT_TABLES = ['testmai', 'access_testmai'];

    /** `db`.`Table` / "table" / table → table (ตัวพิมพ์เล็ก ไม่มีชื่อ DB นำหน้า) */
    private static function sqlTableName(string $raw): string
    {
        $parts = explode('.', str_replace(['`', '"'], '', $raw));

        return strtolower(trim(end($parts)));
    }

    /** ตรวจ + normalize 1 แถวจากไฟล์ แล้วใส่ใน $rows (TestNo ซ้ำ = ใช้แถวหลังสุด) */
    private function addImportRow(array $cols, array $vals, int $no, array &$rows, array &$errors, int &$dup): void
    {
        // ไฟล์สำรองของระบบนี้มี id นำหน้า 1 ค่า
        if (count($vals) === count($cols) + 1 && ctype_digit((string) $vals[0])) {
            array_shift($vals);
        }
        if (count($vals) !== count($cols)) {
            $errors[] = [$no, (string) ($vals[0] ?? ''), 'จำนวนค่าในแถว ('.count($vals).') ไม่ตรงกับคอลัมน์ ('.count($cols).')'];
            return;
        }

        // ชื่อคอลัมน์ไม่สนตัวพิมพ์ (17/12/2569 — dump phpMyAdmin ของลูกค้าเป็นตัวพิมพ์เล็กทั้งหมด testno/tdate/…)
        // + ชื่อสะกดต่าง: tdesc = TDecs
        $known = array_merge(array_keys(self::TEXT_FIELDS), self::NUM_FIELDS, self::DATE_FIELDS, ['App'], array_keys(TestMai::FLAGS));
        $canon = ['tdesc' => 'TDecs'];
        foreach ($known as $k) {
            $canon[strtolower($k)] = $k;
        }
        $cols = array_map(fn ($c) => $canon[strtolower(trim((string) $c))] ?? $c, $cols);

        $raw = array_combine($cols, $vals);
        if (!array_key_exists('TestNo', $raw)) {
            $errors[] = [$no, '', 'ไฟล์ไม่มีคอลัมน์ TestNo'];
            return;
        }

        $raw   = array_intersect_key($raw, array_flip($known));   // ตัดคอลัมน์ที่ระบบไม่รู้จัก

        $testno = trim((string) $raw['TestNo']);
        if ($testno === '') {
            $errors[] = [$no, '', 'ไม่มี TestNo'];
            return;
        }

        foreach (self::TEXT_FIELDS as $f => $max) {
            if (isset($raw[$f]) && mb_strlen(trim((string) $raw[$f])) > $max) {
                $errors[] = [$no, $testno, $f.' ยาวเกิน '.$max.' ตัวอักษร'];
                return;
            }
        }
        foreach (self::NUM_FIELDS as $f) {
            if (isset($raw[$f]) && trim((string) $raw[$f]) !== '' && !is_numeric(trim((string) $raw[$f]))) {
                $errors[] = [$no, $testno, $f.' ไม่ใช่ตัวเลข'];
                return;
            }
        }
        foreach (self::DATE_FIELDS as $f) {
            $v = trim((string) ($raw[$f] ?? ''));
            if ($v !== '' && !str_starts_with($v, '0000-00-00') && strtotime($v) === false) {
                $errors[] = [$no, $testno, $f.' ไม่ใช่วันที่'];
                return;
            }
        }

        $row           = $this->normalizeRow($raw);
        $row['TestNo'] = $testno;

        if (isset($rows[$testno])) {
            $dup++;
        }
        $rows[$testno] = $row;
    }

    /**
     * ทำค่าให้อยู่รูปเดียวกันทั้งจากไฟล์และจาก DB เพื่อเทียบ "ต่าง/เท่า"
     * ข้อความ trim (ว่าง = null) · ตัวเลข ปัด 4 ตำแหน่ง · วันที่ Y-m-d H:i:s · ธง '0'/'1'
     * คืนเฉพาะคอลัมน์ที่มีใน $raw
     */
    private function normalizeRow(array $raw): array
    {
        $out = [];
        foreach (self::TEXT_FIELDS as $f => $max) {
            if (array_key_exists($f, $raw)) {
                $v       = $raw[$f] === null ? '' : trim((string) $raw[$f]);
                $out[$f] = $v === '' ? null : $v;
            }
        }
        foreach (self::NUM_FIELDS as $f) {
            if (array_key_exists($f, $raw)) {
                $v       = $raw[$f] === null ? '' : trim((string) $raw[$f]);
                $out[$f] = is_numeric($v) ? round((float) $v, 4) : null;
            }
        }
        foreach (self::DATE_FIELDS as $f) {
            if (array_key_exists($f, $raw)) {
                $v       = $raw[$f] === null ? '' : trim((string) $raw[$f]);
                $t       = ($v === '' || str_starts_with($v, '0000-00-00')) ? false : strtotime($v);
                $out[$f] = $t === false ? null : date('Y-m-d H:i:s', $t);
            }
        }
        foreach (array_merge(['App'], array_keys(TestMai::FLAGS)) as $f) {
            if (array_key_exists($f, $raw)) {
                $out[$f] = ((int) $raw[$f]) !== 0 ? '1' : '0';
            }
        }

        return $out;
    }

    /** ค่าของคอลัมน์ที่ระบบรู้จัก ในรูปเดียวกับที่ใช้เทียบ (normalizeRow) */
    private function snapshot(array $attrs): array
    {
        $known = array_merge(array_keys(self::TEXT_FIELDS), self::NUM_FIELDS, self::DATE_FIELDS, ['App'], array_keys(TestMai::FLAGS));

        return $this->normalizeRow(array_intersect_key($attrs, array_flip($known)) + array_fill_keys($known, null));
    }

    /**
     * บันทึกประวัติ 1 แถว (tb_testmai_history)
     * changes = {col: [เดิม, ใหม่]} — เพิ่ม/ลบ = ทุกช่องที่มีค่า · แก้ไข = เฉพาะที่เปลี่ยน (ไม่เปลี่ยนเลย = ไม่บันทึก)
     */
    private function logHistory(string $action, ?int $id, ?array $before, ?array $after, string $note = ''): void
    {
        $row = $this->historyRow($action, $id, $before, $after, $note);
        if ($row) {
            TestMaiHistory::create($row);
        }
    }

    /** แถวประวัติ 1 แถว (changes เป็น array) — แก้ไขแต่ไม่เปลี่ยนเลย = null */
    private function historyRow(string $action, ?int $id, ?array $before, ?array $after, string $note = ''): ?array
    {
        $changes = [];
        foreach (array_keys($after ?? $before ?? []) as $col) {
            $old = $before[$col] ?? null;
            $new = $after[$col] ?? null;
            if ($action === 'update' ? $old !== $new : ($old ?? $new) !== null && ($old ?? $new) !== '0') {
                $changes[$col] = [$old, $new];
            }
        }
        if ($action === 'update' && !$changes) {
            return null;
        }

        [$byType, $by, $byName] = $this->accountInfo();

        return [
            'testmai_id'      => $id,
            'action'          => $action,
            'old_TestNo'      => $before['TestNo'] ?? null,
            'new_TestNo'      => $after['TestNo'] ?? null,
            'changes'         => $changes,
            'changed_by_type' => $byType,
            'changed_by'      => $by,
            'changed_by_name' => mb_substr(($byName ?? 'ไม่ทราบผู้ทำ').$note, 0, 150),
            'changed_at'      => now(),
        ];
    }

    /** จำนวนแถวสูงสุดของ "ประวัติทั้งหมด" */
    private const HISTORY_LIMIT = 500;

    /**
     * ประวัติการแก้ไข — คืน HTML ให้ยัดลง modal
     * id = เฉพาะใบนั้น (ปุ่มในแถว — ตาม testmai_id เพราะ TestNo เปลี่ยนได้) · ไม่ส่ง = ทุกใบ (รวมที่ถูกลบ)
     * search = LIKE TestNo ก่อน/หลัง · จำกัด HISTORY_LIMIT แถวล่าสุด
     */
    public function history()
    {
        $id     = (int) request('id');
        $search = trim((string) request('search'));

        $q = TestMaiHistory::query()
            ->when($id > 0, fn ($q) => $q->where('testmai_id', $id))
            ->when($id <= 0 && $search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('old_TestNo', 'like', "%{$search}%")
                      ->orWhere('new_TestNo', 'like', "%{$search}%");
                });
            });

        $total = (clone $q)->count();
        $rows  = $q->orderByDesc('changed_at')->orderByDesc('id')->limit(self::HISTORY_LIMIT)->get();

        return response()->json([
            'status' => 200,
            'data'   => view('testmai.history-table', [
                'rows'    => $rows,
                'total'   => $total,
                'limit'   => self::HISTORY_LIMIT,
                'actions' => TestMaiHistory::ACTIONS,
            ])->render(),
        ]);
    }

    /** [type, id, ชื่อ] ของบัญชีที่ล็อกอิน */
    private function accountInfo(): array
    {
        // จำไว้ต่อ request — นำเข้าเรียกทีละใบหลายพันครั้ง
        if ($this->accountCache !== null) {
            return $this->accountCache;
        }

        return $this->accountCache = $this->resolveAccountInfo();
    }

    private ?array $accountCache = null;

    private function resolveAccountInfo(): array
    {
        $account = AccessControl::currentAccount();
        if ($account instanceof Emp) {
            return ['emp', $account->empno, trim($account->empname.' '.$account->empsur) ?: $account->empno];
        }
        if ($account) {
            return ['user', (string) $account->id, $account->name];
        }

        return [null, null, null];
    }

    private function cleanupImportFiles(): void
    {
        foreach (\Storage::files(self::IMPORT_DIR) as $f) {
            if (\Storage::lastModified($f) < time() - 86400) {
                \Storage::delete($f);
            }
        }
    }

    /** คีย์บัญชีที่ล็อกอิน — ผูกผลสรุปกับคนที่อัปโหลด */
    private function accountKey(): string
    {
        $account = AccessControl::currentAccount();
        if ($account instanceof Emp) {
            return 'emp:'.$account->empno;
        }

        return $account ? 'user:'.$account->id : 'guest:';
    }

    /** Y-m-d หรือ d/m/Y → Y-m-d · ไม่ใช่วันที่จริง = null */
    private function parseDate(string $raw): ?string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $raw, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $raw, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** แสดงตัวเลข ทศนิยมอย่างน้อย 2 ตำแหน่ง ตัดศูนย์ท้ายจาก 4 (แบบหน้าราคาทุน) */
    private function money($v): string
    {
        $s = number_format((float) $v, 4);
        $s = rtrim(rtrim($s, '0'), '.');
        $dot = strpos($s, '.');
        if ($dot === false) {
            return $s.'.00';
        }

        return strlen($s) - $dot - 1 < 2 ? $s.'0' : $s;
    }
}
