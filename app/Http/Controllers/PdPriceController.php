<?php

namespace App\Http\Controllers;

use App\Models\Emp;
use App\Models\PdPrice;
use App\Models\PdPriceHistory;
use App\Services\AccessControl;
use App\Services\ProductPriceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;

/**
 * ราคาทุน (master) — ตาราง `pdprice` — เมนู Settings (15/12/2569 ตามที่ผู้ใช้สั่ง)
 *
 * โครงมิเรอร์จาก ColorRateController (DataTables serverSide + modal ฟอร์ม)
 * ตารางมี `id` จึงใช้ id ชี้แถว · PdCode ห้ามซ้ำ (กันที่แอป — ตารางไม่มี unique index)
 *
 * ⚠ ราคาทุนเป็นตัวตั้งต้นของราคาขาย 1/2/3 ทั้งระบบ (ProductPriceService)
 *   แก้/ลบ = ราคาบนทุกหน้า + ด่านราคาตอนบันทึกใบสั่งซื้อเปลี่ยนทันที
 */
class PdPriceController extends Controller
{
    public function index()
    {
        return view('pdprice.index', [
            'total' => PdPrice::count(),
        ]);
    }

    public function datatable(ProductPriceService $prices)
    {
        $items = PdPrice::select(['id', 'PdCode', 'Price'])
            ->when(trim((string) request('search')), function ($q, $search) {
                $q->where('PdCode', 'like', "%{$search}%");
            })
            // ลำดับเริ่มต้น = รหัสสินค้า (เติมเฉพาะตอนผู้ใช้ยังไม่คลิก sort คอลัมน์อื่น)
            ->when(empty(request('order')), function ($q) {
                $q->orderBy('PdCode', 'asc');
            });

        return DataTables::of($items)
            ->editColumn('Price', function ($i) {
                return $this->money($i->Price);
            })
            // ราคาขาย 1/2/3 ที่คิดได้จากราคาทุนนี้ (แสดงอย่างเดียว · จำนวนเต็มเหมือนหน้าอื่น)
            ->addColumn('sell', function ($i) use ($prices) {
                if ($i->Price === null) {
                    return '<span class="text-muted">-</span>';
                }
                $r = $prices->quote((string) $i->PdCode, (float) $i->Price);
                $p = $r['prices'] ?? null;
                if (!$p || ($p['price_1'] ?? null) === null) {
                    return '<span class="text-muted small">'.e($r['reason'] ?? 'คิดราคาไม่ได้').'</span>';
                }

                return e(number_format($p['price_1']).' / '.number_format($p['price_2']).' / '.number_format($p['price_3']));
            })
            ->addColumn('btnaction', function ($item) {
                return '<div class="d-flex justify-content-center gap-1">
                            <button type="button" class="btn btn-sm btn-icon btn-info waves-effect btn_history" data-id="'.$item->id.'" data-code="'.e($item->PdCode).'" title="ประวัติการแก้ไข">
                                <i class="ti ti-history ti-sm"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-icon btn-warning btn_edit" data-id="'.$item->id.'" title="แก้ไข">
                                <i class="ti ti-pencil ti-sm"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-icon btn-danger btn_delete" data-id="'.$item->id.'" data-code="'.e($item->PdCode).'" title="ลบ">
                                <i class="ti ti-trash ti-sm"></i>
                            </button>
                        </div>';
            })
            ->rawColumns(['sell', 'btnaction'])
            ->make(true);
    }

    public function edit()
    {
        $id   = (int) request('id');
        $item = $id > 0 ? PdPrice::find($id) : null;

        return response()->json([
            'status' => 200,
            'data'   => view('pdprice.pdprice-form', ['item' => $item])->render(),
        ]);
    }

    public function store(Request $request)
    {
        // ช่องราคาใช้ js-comma — ถอดคอมมาก่อน validate (กันยิงตรงแล้วโดน numeric ตีกลับ)
        $request->merge([
            'PdCode' => trim((string) $request->input('PdCode')),
            'Price'  => str_replace(',', '', trim((string) $request->input('Price'))),
        ]);

        $validator = Validator::make($request->all(), [
            'PdCode' => 'required|string|max:17',
            'Price'  => 'required|numeric|min:0|max:999999999999999',
        ], [
            'PdCode.required' => 'กรุณากรอกรหัสสินค้า',
            'PdCode.max'      => 'รหัสสินค้ายาวเกิน 17 ตัวอักษร',
            'Price.required'  => 'กรุณากรอกราคาทุน',
            'Price.numeric'   => 'ราคาทุนต้องเป็นตัวเลข',
            'Price.min'       => 'ราคาทุนต้องไม่ติดลบ',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
            ]);
        }

        $id   = (int) $request->input('id');
        $code = $request->input('PdCode');

        // รหัสห้ามซ้ำ (ไม่นับแถวตัวเองตอนแก้ไข)
        $dup = PdPrice::where('PdCode', $code)->when($id > 0, fn ($q) => $q->where('id', '<>', $id))->exists();
        if ($dup) {
            return response()->json([
                'status'  => 422,
                'message' => 'รหัสสินค้า '.$code.' มีราคาทุนอยู่แล้ว',
            ]);
        }

        $data = ['PdCode' => $code, 'Price' => round((float) $request->input('Price'), 4)];

        // pdprice + tb_pdprice_history เป็น InnoDB ทั้งคู่ ⇒ ทรานแซกชันย้อนได้จริง
        if ($id > 0) {
            $item = PdPrice::find($id);
            if (!$item) {
                return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการแก้ไข']);
            }
            DB::transaction(function () use ($item, $data) {
                $before = clone $item;
                $item->forceFill($data)->save();
                $this->logHistory('update', $before, $item);
            });
        } else {
            DB::transaction(function () use ($data) {
                $item = PdPrice::create($data);
                $this->logHistory('create', null, $item);
            });
        }

        return response()->json([
            'status'  => 200,
            'message' => $id > 0 ? 'แก้ไขข้อมูลสำเร็จ' : 'เพิ่มข้อมูลสำเร็จ',
        ]);
    }

    public function destroy(Request $request)
    {
        $item = PdPrice::find((int) $request->input('id'));

        if (!$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการลบ']);
        }

        DB::transaction(function () use ($item) {
            $this->logHistory('delete', $item, null);
            $item->delete();
        });

        return response()->json(['status' => 200, 'message' => 'ลบข้อมูลสำเร็จ']);
    }

    // ─────────── นำเข้าไฟล์ราคาทุน (15/12/2569) ───────────
    //
    // ขั้นตอน: importPreview (อ่านไฟล์ + สรุป เพิ่ม/แก้/ไม่เปลี่ยน/ผิดพลาด — ยังไม่เขียน DB)
    //        → importConfirm (เขียนตามที่สรุปไว้ ในทรานแซกชันเดียว + บันทึกประวัติ)
    // · เพิ่มรหัสที่ยังไม่มี · แก้ราคาที่ต่าง · **ไม่ลบรหัสที่ไม่มีในไฟล์** (แค่นับให้ดู)
    // · ไฟล์ส่งมาเป็น "ข้อความ" (ฟิลด์ content) ไม่ใช่ file upload —
    //   php83 ของ XAMPP ตั้ง upload_max_filesize 2M แต่ไฟล์ลูกค้า 2.6MB · post_max_size 8M ยังพอ
    // · รับ 2 แบบ: dump SQL (INSERT INTO ... VALUES ('code','price') — 2 ค่า หรือ 3 ค่ามี id นำหน้า)
    //   และ CSV/TXT (รหัส, ราคา — คั่นด้วย , ; หรือ tab · แถวหัวตารางข้ามให้เอง)

    /** แสดงรายการในหน้าสรุปไม่เกินเท่านี้ต่อกลุ่ม (นับจำนวนครบเสมอ) */
    private const IMPORT_SHOW_LIMIT = 300;

    /** โฟลเดอร์เก็บผลสรุปที่รอยืนยัน (storage/app/…) */
    private const IMPORT_DIR = 'pdprice-import';

    public function importPreview(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $content  = (string) $request->input('content', '');
        $fileName = mb_substr(trim((string) $request->input('file_name', 'ไฟล์')), 0, 100);

        if (trim($content) === '') {
            return response()->json(['status' => 422, 'message' => 'ไฟล์ว่าง หรืออ่านไฟล์ไม่ได้']);
        }

        $parsed = $this->parseImportContent($content);
        if (!$parsed['rows']) {
            return response()->json([
                'status'  => 422,
                'message' => $parsed['fatal'] ?? 'ไม่พบข้อมูลราคาทุนในไฟล์ — รองรับไฟล์ .sql (INSERT INTO pdprice … VALUES) หรือ .csv/.txt (รหัส, ราคา)',
                'errors'  => array_slice($parsed['errors'], 0, 20),
            ]);
        }

        // เทียบกับตารางปัจจุบัน
        $db = [];
        foreach (PdPrice::query()->get(['id', 'PdCode', 'Price']) as $r) {
            $db[trim($r->PdCode)] = $r->Price === null ? null : round((float) $r->Price, 4);
        }

        $add = $update = [];
        $same = 0;
        foreach ($parsed['rows'] as $code => $price) {
            if (!array_key_exists($code, $db)) {
                $add[] = ['code' => $code, 'new' => $price];
            } elseif ($db[$code] === null || abs($db[$code] - $price) > 0.00005) {
                $update[] = ['code' => $code, 'old' => $db[$code], 'new' => $price];
            } else {
                $same++;
            }
        }
        $notInFile = count(array_diff_key($db, $parsed['rows']));

        // เก็บผลสรุปไว้รอยืนยัน — ผูกกับบัญชีที่ทำ
        $this->cleanupImportFiles();
        $token = bin2hex(random_bytes(16));
        \Storage::put(self::IMPORT_DIR.'/'.$token.'.json', json_encode([
            'account'   => $this->accountKey(),
            'file_name' => $fileName,
            'created'   => now()->toDateTimeString(),
            'add'       => $add,
            'update'    => $update,
        ]));

        return response()->json([
            'status'   => 200,
            'token'    => $token,
            'html'     => view('pdprice.import-summary', [
                'fileName'  => $fileName,
                'format'    => $parsed['format'],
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
            'changes'  => count($add) + count($update),
        ]);
    }

    public function importConfirm(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $token = (string) $request->input('token');
        $path  = self::IMPORT_DIR.'/'.$token.'.json';
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !\Storage::exists($path)) {
            return response()->json(['status' => 422, 'message' => 'ไม่พบผลสรุปที่รอยืนยัน (อาจหมดอายุ) — กรุณาอัปโหลดไฟล์ใหม่']);
        }

        $data = json_decode(\Storage::get($path), true) ?: [];
        if (($data['account'] ?? null) !== $this->accountKey()) {
            return response()->json(['status' => 403, 'message' => 'ผลสรุปนี้ไม่ใช่ของบัญชีที่ล็อกอินอยู่']);
        }

        $note = ' (นำเข้าไฟล์ '.($data['file_name'] ?? '').')';
        [$byType, $by, $byName] = $this->accountInfo();
        $byName = mb_substr(($byName ?? 'ไม่ทราบผู้ทำ').$note, 0, 150);
        $now    = now();

        $added = $updated = $skipped = 0;

        // pdprice + tb_pdprice_history เป็น InnoDB ⇒ ทั้งชุดสำเร็จหรือย้อนทั้งชุด
        DB::transaction(function () use ($data, $byType, $by, $byName, $now, &$added, &$updated, &$skipped) {
            // ค่าปัจจุบัน ณ ตอนยืนยัน — กันกรณีมีคนแก้ระหว่างดูสรุป
            $codes = array_merge(array_column($data['add'] ?? [], 'code'), array_column($data['update'] ?? [], 'code'));
            $cur = [];
            foreach (array_chunk($codes, 1000) as $chunk) {
                foreach (PdPrice::whereIn('PdCode', $chunk)->get(['id', 'PdCode', 'Price']) as $r) {
                    $cur[trim($r->PdCode)] = $r;
                }
            }

            $hist = [];
            $histRow = function ($id, $action, $oldCode, $newCode, $old, $new) use ($byType, $by, $byName, $now) {
                return [
                    'pdprice_id' => $id, 'action' => $action,
                    'old_PdCode' => $oldCode, 'new_PdCode' => $newCode, 'old_Price' => $old, 'new_Price' => $new,
                    'changed_by_type' => $byType, 'changed_by' => $by, 'changed_by_name' => $byName, 'changed_at' => $now,
                ];
            };

            // รวมทั้ง 2 กลุ่มแล้วตัดสินใหม่จากค่าปัจจุบัน
            $toInsert = [];
            foreach (array_merge($data['add'] ?? [], $data['update'] ?? []) as $c) {
                $code = $c['code'];
                $new  = round((float) $c['new'], 4);
                if (!isset($cur[$code])) {
                    $toInsert[$code] = $new;
                    continue;
                }
                $row = $cur[$code];
                $old = $row->Price === null ? null : round((float) $row->Price, 4);
                if ($old !== null && abs($old - $new) <= 0.00005) {
                    $skipped++;
                    continue;
                }
                PdPrice::where('id', $row->id)->update(['Price' => $new]);
                $hist[] = $histRow($row->id, 'update', $row->PdCode, $row->PdCode, $old, $new);
                $updated++;
            }

            foreach (array_chunk($toInsert, 500, true) as $chunk) {
                PdPrice::insert(array_map(fn ($code, $price) => ['PdCode' => $code, 'Price' => $price], array_keys($chunk), $chunk));
                foreach (PdPrice::whereIn('PdCode', array_keys($chunk))->get(['id', 'PdCode', 'Price']) as $r) {
                    $hist[] = $histRow($r->id, 'create', null, $r->PdCode, null, round((float) $r->Price, 4));
                }
                $added += count($chunk);
            }

            foreach (array_chunk($hist, 500) as $chunk) {
                PdPriceHistory::insert($chunk);
            }
        });

        \Storage::delete($path);

        return response()->json([
            'status'  => 200,
            'message' => 'นำเข้าสำเร็จ — เพิ่ม '.number_format($added).' รหัส · แก้ราคา '.number_format($updated).' รหัส'
                .($skipped ? ' · ข้าม '.number_format($skipped).' รหัส (ราคาตรงกันอยู่แล้ว)' : ''),
            'added'   => $added,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);
    }

    /**
     * อ่านเนื้อไฟล์ → ['format', 'rows' => [code => price], 'count', 'dup', 'errors' => [[line, text, reason]]]
     * รหัสซ้ำในไฟล์ = ใช้แถวหลังสุด (นับใน dup)
     */
    private function parseImportContent(string $content): array
    {
        // ตัด BOM + ทำให้ขึ้นบรรทัดเหมือนกัน
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $content = str_replace(["\r\n", "\r"], "\n", $content);

        $rows = [];
        $errors = [];
        $count = $dup = 0;

        $add = function ($line, $code, $price, $raw) use (&$rows, &$errors, &$count, &$dup) {
            $count++;
            $code  = trim((string) $code);
            $price = trim(str_replace(',', '', (string) $price));
            if ($code === '') {
                $errors[] = [$line, $raw, 'ไม่มีรหัสสินค้า'];
            } elseif (mb_strlen($code) > 17) {
                $errors[] = [$line, $raw, 'รหัสสินค้ายาวเกิน 17 ตัวอักษร'];
            } elseif ($price === '' || strtoupper($price) === 'NULL' || !is_numeric($price)) {
                $errors[] = [$line, $raw, 'ราคาไม่ใช่ตัวเลข'];
            } elseif ((float) $price < 0) {
                $errors[] = [$line, $raw, 'ราคาติดลบ'];
            } elseif ((float) $price > 999999999999999) {
                $errors[] = [$line, $raw, 'ราคาสูงเกินที่เก็บได้'];
            } else {
                if (array_key_exists($code, $rows)) {
                    $dup++;
                }
                $rows[$code] = round((float) $price, 4);
            }
        };

        $lines = explode("\n", $content);

        $skipped = [];
        if (stripos($content, 'INSERT INTO') !== false) {
            $format  = 'SQL';
            $matched = 0;
            // อ่านทีละ "คำสั่ง" INSERT จนถึง ; (17/12/2569) — dump ของ phpMyAdmin วางแต่ละแถว
            // ('…', 60), ไว้คนละบรรทัดกับ VALUES ⇒ เดิมอ่านแค่บรรทัดเดียวกับ VALUES จึงไม่เจอข้อมูล
            preg_match_all('/INSERT\s+INTO\s+([`"\w.]+)\s*(?:\(([^)]*)\))?\s*VALUES\s*/i', $content, $stmts, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($stmts as $st) {
                $start = $st[0][1] + strlen($st[0][0]);
                // หาจุดจบคำสั่ง = ; ที่อยู่นอกเครื่องหมายคำพูด
                $end = strlen($content);
                $inQ = false;
                for ($p = $start, $n = strlen($content); $p < $n; $p++) {
                    $ch = $content[$p];
                    if ($inQ) {
                        if ($ch === '\\') {
                            $p++;
                        } elseif ($ch === "'") {
                            $inQ = false;
                        }
                    } elseif ($ch === "'") {
                        $inQ = true;
                    } elseif ($ch === ';') {
                        $end = $p;
                        break;
                    }
                }
                $body = substr($content, $start, $end - $start);

                // รับเฉพาะตาราง pdprice / access_pdprice (15/12/2569 ตามที่ผู้ใช้สั่ง) — ตารางอื่นนับไว้บอกในสรุป
                $table = self::sqlTableName($st[1][0]);
                if (!in_array($table, self::IMPORT_TABLES, true)) {
                    $key = $table ?: '(ไม่ทราบชื่อ)';
                    $skipped[$key] = ($skipped[$key] ?? 0) + 1;
                    continue;
                }
                $matched++;

                // มีรายชื่อคอลัมน์ (`PdCode`, `Price`) = เลือกค่าตามชื่อ ไม่ต้องเดาจากจำนวนค่า
                $codeIdx = $priceIdx = null;
                if (isset($st[2]) && $st[2][1] >= 0) {
                    $cols = array_map(fn ($c) => strtolower(trim($c, " \t\n`\"")), explode(',', $st[2][0]));
                    $ci = array_search('pdcode', $cols, true);
                    $pi = array_search('price', $cols, true);
                    if ($ci !== false && $pi !== false) {
                        $codeIdx = $ci;
                        $priceIdx = $pi;
                    }
                }

                // ทุก tuple ในคำสั่ง (รองรับหลายแถว / หลายบรรทัด)
                preg_match_all("/\\(((?:'(?:[^'\\\\]|\\\\.)*'|[^'()])*)\\)/", $body, $m, PREG_OFFSET_CAPTURE);
                foreach ($m[1] as [$inner, $off]) {
                    $lineNo = substr_count($content, "\n", 0, $start + $off) + 1;
                    $vals = array_map(function ($v) {
                        $v = trim($v);
                        if (strlen($v) >= 2 && $v[0] === "'" && substr($v, -1) === "'") {
                            $v = stripslashes(substr($v, 1, -1));
                        }
                        return $v;
                    }, str_getcsv($inner, ',', "'", '\\'));
                    $raw = mb_substr('('.$inner.')', 0, 80);
                    if ($codeIdx !== null && isset($vals[$codeIdx], $vals[$priceIdx])) {
                        $add($lineNo, $vals[$codeIdx], $vals[$priceIdx], $raw);
                    } elseif ($codeIdx === null && count($vals) === 2) {
                        $add($lineNo, $vals[0], $vals[1], $raw);
                    } elseif ($codeIdx === null && count($vals) === 3) {  // (id, PdCode, Price) — ไฟล์สำรองของระบบนี้
                        $add($lineNo, $vals[1], $vals[2], $raw);
                    } else {
                        $count++;
                        $errors[] = [$lineNo, $raw, 'จำนวนค่าในแถวไม่ตรงกับคอลัมน์ (รหัส, ราคา)'];
                    }
                }
            }
        } else {
            $format = 'CSV';
            // ตัวคั่นตัดสินครั้งเดียวทั้งไฟล์ (ดู 50 บรรทัดแรก) — ถ้าตัดสินทีละบรรทัด
            // แถว "รหัส;1,500.25" จะถูกแยกด้วยคอมมาผิด ๆ
            $sample = array_slice(array_filter($lines, fn ($l) => trim($l) !== ''), 0, 50);
            $sampleText = implode("\n", $sample);
            if (str_contains($sampleText, "\t")) {
                $delim = "\t";
            } elseif (count(array_filter($sample, fn ($l) => str_contains($l, ';'))) >= max(1, intdiv(count($sample), 2))) {
                $delim = ';';
            } else {
                $delim = ',';
            }
            $format = 'CSV ('.($delim === "\t" ? 'tab' : $delim).')';

            foreach ($lines as $i => $line) {
                if (trim($line) === '') {
                    continue;
                }
                $vals = str_getcsv($line, $delim);
                $raw  = mb_substr(trim($line), 0, 80);
                if (count($vals) < 2) {
                    $count++;
                    $errors[] = [$i + 1, $raw, 'ต้องมี 2 คอลัมน์ (รหัส, ราคา)'];
                    continue;
                }
                // คั่นด้วยคอมมา แต่ราคามีคอมมาหลักพันที่ไม่ได้ครอบ "…" ⇒ ราคาถูกแยกเป็น 2 ช่อง
                if ($delim === ',' && isset($vals[2]) && preg_match('/^\d{3}(\.\d+)?$/', trim($vals[2]))) {
                    $count++;
                    $errors[] = [$i + 1, $raw, 'ราคามีคอมมาหลักพันโดยไม่ได้ครอบด้วยเครื่องหมายคำพูด'];
                    continue;
                }
                if (preg_match('/[;,\t]/', $vals[0])) {
                    $count++;
                    $errors[] = [$i + 1, $raw, 'รหัสสินค้ามีตัวคั่น (, ; หรือ tab) — ตรวจรูปแบบไฟล์'];
                    continue;
                }
                // แถวหัวตาราง (ราคาไม่ใช่ตัวเลข) ในบรรทัดแรก ๆ — ข้าม
                if ($count === 0 && !is_numeric(trim(str_replace(',', '', $vals[1])))) {
                    continue;
                }
                $add($i + 1, $vals[0], $vals[1], $raw);
            }
        }

        if ($format === 'SQL' && $matched === 0) {
            $found = $skipped ? ' — ในไฟล์เป็นข้อมูลตาราง '.implode(', ', array_keys($skipped)) : '';
            $fatal = 'ไฟล์นี้ไม่ใช่ข้อมูลตาราง pdprice'.$found.' · ต้องเป็นไฟล์ที่มี INSERT INTO pdprice';
        }

        return compact('format', 'rows', 'count', 'dup', 'errors', 'skipped') + ['fatal' => $fatal ?? null];
    }

    /** ชื่อตารางที่รับนำเข้า (ตัวพิมพ์เล็ก) */
    private const IMPORT_TABLES = ['pdprice', 'access_pdprice'];

    /** `db`.`Table` / "table" / table → table (ตัวพิมพ์เล็ก ไม่มีชื่อ DB นำหน้า) */
    private static function sqlTableName(string $raw): string
    {
        $parts = explode('.', str_replace(['`', '"'], '', $raw));

        return strtolower(trim(end($parts)));
    }

    /** ลบผลสรุปที่ค้างเกิน 1 วัน */
    private function cleanupImportFiles(): void
    {
        foreach (\Storage::files(self::IMPORT_DIR) as $f) {
            if (\Storage::lastModified($f) < time() - 86400) {
                \Storage::delete($f);
            }
        }
    }

    /** คีย์บัญชีที่ล็อกอิน (emp:empno / user:id) — ใช้ผูกผลสรุปกับคนที่อัปโหลด */
    private function accountKey(): string
    {
        [$type, $by] = $this->accountInfo();

        return $type.':'.$by;
    }

    /** [type, id, ชื่อ] ของบัญชีที่ล็อกอิน */
    private function accountInfo(): array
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

    /** จำนวนแถวสูงสุดของ "ประวัติทั้งหมด" */
    private const HISTORY_LIMIT = 500;

    /**
     * ประวัติการแก้ไขราคาทุน — คืน HTML ให้ยัดลง modal
     * ส่ง id = เฉพาะแถวนั้น (ปุ่มในแถว — ตาม pdprice_id เพราะรหัสเปลี่ยนได้)
     * ไม่ส่ง = ทุกรหัส (รวมที่ถูกลบแล้ว) · search = LIKE รหัสก่อน/หลัง · จำกัด HISTORY_LIMIT แถวล่าสุด
     */
    public function history()
    {
        $id     = (int) request('id');
        $search = trim((string) request('search'));

        $q = PdPriceHistory::query()
            ->when($id > 0, fn ($q) => $q->where('pdprice_id', $id))
            ->when($id <= 0 && $search !== '', function ($q) use ($search) {
                $q->where(function ($w) use ($search) {
                    $w->where('old_PdCode', 'like', "%{$search}%")
                      ->orWhere('new_PdCode', 'like', "%{$search}%");
                });
            });

        $total = (clone $q)->count();
        $rows  = $q->orderByDesc('changed_at')->orderByDesc('id')->limit(self::HISTORY_LIMIT)->get();

        return response()->json([
            'status' => 200,
            'count'  => $total,
            'data'   => view('pdprice.history-table', [
                'rows'    => $rows,
                'total'   => $total,
                'limit'   => self::HISTORY_LIMIT,
                'single'  => $id > 0,
                'actions' => PdPriceHistory::ACTIONS,
            ])->render(),
        ]);
    }

    /**
     * บันทึกประวัติ 1 แถว — แก้ไขแต่ค่าไม่เปลี่ยนเลย = ไม่บันทึก
     */
    private function logHistory(string $action, ?PdPrice $before, ?PdPrice $after): void
    {
        $old = [
            'old_PdCode' => $before?->PdCode,
            'old_Price'  => $before && $before->Price !== null ? round((float) $before->Price, 4) : null,
        ];
        $new = [
            'new_PdCode' => $after?->PdCode,
            'new_Price'  => $after && $after->Price !== null ? round((float) $after->Price, 4) : null,
        ];

        if ($action === 'update' && array_values($old) === array_values($new)) {
            return;
        }

        // ผู้ทำ — ระบบมีบัญชี 2 แบบ (emp = พนักงาน, user = admin) · เก็บชื่อ ณ ตอนนั้นไว้ด้วย
        $account = AccessControl::currentAccount();
        $byType = $by = $byName = null;
        if ($account instanceof Emp) {
            $byType = 'emp';
            $by     = $account->empno;
            $byName = trim($account->empname.' '.$account->empsur) ?: $account->empno;
        } elseif ($account) {
            $byType = 'user';
            $by     = (string) $account->id;
            $byName = $account->name;
        }

        PdPriceHistory::create([
            'pdprice_id'      => ($after ?? $before)?->id,
            'action'          => $action,
            'changed_by_type' => $byType,
            'changed_by'      => $by,
            'changed_by_name' => $byName !== null ? mb_substr($byName, 0, 150) : null,
            'changed_at'      => now(),
        ] + $old + $new);
    }

    /** ราคาทุนเก็บ 4 ตำแหน่ง — แสดงอย่างน้อย 2 ตำแหน่ง ตัดศูนย์ท้ายที่เกิน */
    private function money($v): string
    {
        if ($v === null || $v === '') {
            return '-';
        }
        $s = number_format((float) $v, 4);

        return preg_replace('/(\.\d\d)0{1,2}$/', '$1', $s);
    }
}
