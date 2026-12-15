<?php

namespace App\Services;

use App\Models\PriceRule;
use Illuminate\Support\Facades\DB;

/**
 * คำนวณราคาขายจากราคาทุน (ตาราง `pdprice` = สำเนาของ PdPrice ในไฟล์ Access)
 *
 *   ราคาขาย 1 = PdPrice.Price × mul ÷ div + add
 *   ราคาขาย 2 = ราคาขาย 1 × 1.14
 *   ราคาขาย 3 = ราคาขาย 2 × 1.30
 *   DB 3-4 / 1-2 Kg. = max(ราคาขาย 2 + 250 / 400, ราคาขาย 3) — เฉพาะรหัสขึ้นต้นด้วย 2 / 36
 *
 * ตัวคูณ/หาร/บวก มาจากตารางเงื่อนไขของลูกค้าใน `config/product_price.php`
 * ซึ่งจับคู่ด้วย "ตัวขึ้นต้น" (และบางแถวมี "ตัวลงท้าย") ของ PdCode
 * — ถ้าผู้ใช้แก้ตัวเลข 3 ช่องนั้นจากหน้าจอ ค่าใน `tb_price_rule` จะทับค่าใน config (ดู rules())
 * ส่วนตัวคูณระหว่างขั้นราคาอยู่ที่ `product_price.tier` ในไฟล์เดียวกัน
 */
class ProductPriceService
{
    /** ตารางราคาทุนบน MySQL (สำเนาของ PdPrice ในไฟล์ Access) */
    private const TABLE_PDPRICE = 'pdprice'; // เดิมชื่อ access_pdprice — เปลี่ยนชื่อ 15/12/2569

    /** ค่า mul/div/add ที่ผู้ใช้แก้ไว้ (rule_key => row) — null = ยังไม่ได้อ่าน */
    private ?array $overrides = null;

    /**
     * ค้นราคาทุน + คำนวณราคาขายจากรหัสสินค้า
     *
     * คืน array เสมอ ให้ controller ตัดสินใจต่อได้ว่าจะโชว์อะไร:
     *   found  = เจอรหัสใน PdPrice ไหม
     *   rule   = เงื่อนไขที่จับคู่ได้ (null = ไม่มีเงื่อนไขรองรับรหัสนี้)
     *   prices = ราคาขาย 1/2/3 ที่คำนวณได้ (null = คำนวณไม่ได้ ดู reason)
     */
    public function lookup(string $code): array
    {
        $code = trim($code);

        if ($code === '') {
            return $this->fail($code, null, 'ยังไม่ได้กรอกรหัสสินค้า');
        }

        $row = $this->findPdPrice($code);

        if (!$row) {
            return $this->fail($code, null, 'ไม่พบรหัสสินค้านี้ในตารางราคาทุน');
        }

        return $this->quote($row->PdCode, (float) $row->Price);
    }

    /**
     * คำนวณราคาขายจาก "ราคาทุนที่ส่งมาเอง" (ไม่ต้องมีรหัสใน `pdprice`)
     *
     * ใช้กับจอที่รู้ต้นทุนอยู่แล้ว — เช่น Test Price ที่ต้นทุนของสูตรที่เพิ่งเทส
     * อยู่ในคอลัมน์ `access_testmai.TNet` (เบอร์ที่เพิ่งตั้งใหม่ยังไม่มีในตารางราคาทุน)
     *
     * รหัสสินค้ายังจำเป็นอยู่ เพราะใช้เลือก "เงื่อนไข" (คูณ/หาร/บวก) ตามตัวขึ้นต้น/ลงท้าย
     * คืน array โครงเดียวกับ lookup() ทุกประการ
     */
    public function quote(string $code, float $base): array
    {
        $code = trim($code);
        $rule = $this->match($code, $base);

        if (!$rule) {
            return $this->fail($code, $base, 'ไม่มีเงื่อนไขราคารองรับรหัสที่ขึ้นต้นด้วยนี้');
        }

        $hasDb = $this->matchedPrefix(strtoupper($code), (array) config('product_price.tier.db_prefix', [])) !== null;

        return $this->compute($code, $base, $rule, $hasDb);
    }

    /**
     * คำนวณราคาจาก SPdCode ของใบเทส (`access_testmai.SPdCode`) — จอ Test Price (19/10/2569)
     *
     * เลือกแถวเงื่อนไขจากตาราง `product_price.spdcode_rules` (SPdCode → key) ตามที่ลูกค้าให้มา
     * แทนการเทียบตัวขึ้นต้นของรหัส · ราคา DB คิดเมื่อ prefix ของแถวนั้นขึ้นต้นด้วย db_prefix (2 / 36)
     */
    public function quoteBySpdCode(string $spdcode, float $base): array
    {
        $spdcode = trim($spdcode);
        $key     = config('product_price.spdcode_rules.' . $spdcode);

        $rule = null;
        if ($key) {
            foreach ($this->rules() as $r) {
                if (($r['key'] ?? null) === $key) {
                    $rule = $r;
                    break;
                }
            }
        }

        if (!$rule) {
            return $this->fail($spdcode, $base, 'ไม่มีเงื่อนไขราคารองรับ SPdCode นี้');
        }

        $dbPrefixes = (array) config('product_price.tier.db_prefix', []);
        $hasDb = false;
        foreach ((array) ($rule['prefix'] ?? []) as $p) {
            if ($this->matchedPrefix(strtoupper($p), $dbPrefixes) !== null) {
                $hasDb = true;
                break;
            }
        }

        return $this->compute($spdcode, $base, $rule, $hasDb);
    }

    /** คิดราคา 1/2/3 + DB จากแถวเงื่อนไขที่เลือกแล้ว (ใช้ร่วมกันทั้ง quote() และ quoteBySpdCode()) */
    private function compute(string $code, float $base, array $rule, bool $hasDb): array
    {
        // แถวที่ลูกค้าตั้งไว้ 0/0/0 (เช่นกลุ่ม "1") = ยังไม่ได้กำหนดสูตร — หารด้วย 0 ไม่ได้
        if ((float) $rule['div'] == 0.0) {
            return $this->fail($code, $base, 'เงื่อนไข "' . $rule['label'] . '" ยังไม่ได้กำหนดสูตรราคา (ตั้งไว้ 0)', $rule);
        }

        // ไล่ขั้นจากค่าที่ยังไม่ปัดเศษ แล้วค่อยปัดตอนแสดงผล — ปัดทีละขั้นจะเพี้ยนสะสม
        $price1 = $base * $rule['mul'] / $rule['div'] + $rule['add'];
        $price2 = $price1 * (float) config('product_price.tier.price_2_from_price_1', 1);
        $price3 = $price2 * (float) config('product_price.tier.price_3_from_price_2', 1);
        // DB 3-4 / 1-2 Kg. = max(ราคาขาย 2 + ตัวบวก, ราคาขาย 3) — เฉพาะรหัสขึ้นต้นด้วย 2 / 36 (15/10/2569)
        $db34 = $db12 = null;
        if ($hasDb) {
            $dbAdd = $this->dbAdds();
            $db34  = max($price2 + $dbAdd['db_3_4'], $price3);
            $db12  = max($price2 + $dbAdd['db_1_2'], $price3);
        }

        return [
            'found'      => true,
            'code'       => $code,
            'base_price' => round($base, 2),
            'rule'       => $rule,
            /* ส่งค่าเต็ม (6 ตำแหน่ง = ตัดแค่เศษ float) ไม่ปัดเป็น 2 ตำแหน่งก่อน — 08/12/2569 ตามที่ผู้ใช้สั่ง
               จอ/รายงานปัดเป็นจำนวนเต็มครั้งเดียวจากค่านี้ (.5 ขึ้นไปปัดขึ้น) · เดิมปัด 2 ตำแหน่งที่นี่แล้วปัดเต็มอีกรอบ
               ⇒ ค่าอย่าง 145.496 กลายเป็น 145.50 → 146 (ที่ถูกคือ 145)
               ⚠ ที่ใช้ราคาช่อง 2 เป็นเกณฑ์ขั้นต่ำ (OrderController) ปัด 2 ตำแหน่งเองให้เกณฑ์เท่าเดิม */
            'prices'     => [
                'price_1' => round($price1, 6),
                'price_2' => round($price2, 6),
                'price_3' => round($price3, 6),
                'db_3_4'  => $db34 !== null ? round($db34, 6) : null,
                'db_1_2'  => $db12 !== null ? round($db12, 6) : null,
            ],
            'reason'     => null,
        ];
    }

    /**
     * หาแถวราคาทุน — เทียบแบบตรงตัวก่อน ไม่เจอค่อยเทียบแบบตัดช่องว่างหัวท้าย
     * (ข้อมูลเก่าบางรหัสมีช่องว่างต่อท้าย)
     *
     * อ่านจาก MySQL `pdprice` (สำเนาของ PdPrice ในไฟล์ Access) — 05/08/2569
     * เพราะเครื่อง server ของลูกค้าไม่มีไฟล์ .mdb และไม่มี ODBC driver
     */
    private function findPdPrice(string $code)
    {
        $row = DB::table(self::TABLE_PDPRICE)
            ->select('PdCode', 'Price')
            ->where('PdCode', $code)
            ->first();

        if ($row) {
            return $row;
        }

        return DB::table(self::TABLE_PDPRICE)
            ->select('PdCode', 'Price')
            ->whereRaw('TRIM(PdCode) = ?', [$code])
            ->first();

        // ── เวอร์ชันอ่านจากไฟล์ Access โดยตรง (ปิดไว้ตอนขึ้น server ให้ลูกค้าทดสอบ) ──
        // ใช้ได้เฉพาะเครื่องที่มี formula_2000.mdb + ODBC driver (ดู ACCESS_DB_PATH ใน .env)
        // $rows = DB::connection('access')
        //     ->select('SELECT PdCode, Price FROM PdPrice WHERE PdCode = ?', [$code]);
        //
        // if ($rows) {
        //     return $rows[0];
        // }
        //
        // $rows = DB::connection('access')
        //     ->select('SELECT PdCode, Price FROM PdPrice WHERE TRIM(PdCode) = ?', [$code]);
        //
        // return $rows[0] ?? null;
    }

    /**
     * ตารางเงื่อนไขที่ใช้จริง = โครงจาก config + ตัวเลข mul/div/add ที่ผู้ใช้แก้ไว้ทับ (10/08/2569)
     *
     * ค่าที่ผู้ใช้แก้อยู่ในตาราง `tb_price_rule` ผูกด้วย rule_key
     * แถวไหนยังไม่เคยถูกแก้ = ใช้ค่าตั้งต้นจาก config ตามเดิม
     *
     * แต่ละแถวจะมี key เพิ่มมาให้ตรวจย้อนได้:
     *   is_custom  = แถวนี้ถูกแก้จากหน้าจอแล้วหรือยัง
     *   default    = ค่าตั้งต้นใน config (ไว้ให้ปุ่ม "คืนค่าตั้งต้น" และไว้เทียบ)
     */
    public function rules(): array
    {
        $overrides = $this->overrides();

        return array_map(function ($rule) use ($overrides) {
            $key = $rule['key'] ?? null;

            $rule['default']   = ['mul' => $rule['mul'], 'div' => $rule['div'], 'add' => $rule['add']];
            $rule['is_custom'] = false;

            if ($key !== null && isset($overrides[$key])) {
                $row = $overrides[$key];

                $rule['mul']        = (float) $row->mul;
                $rule['div']        = (float) $row->div;
                $rule['add']        = (float) $row->add;
                $rule['is_custom']  = true;
                $rule['updated_by'] = $row->updated_by;
                $rule['updated_at'] = $row->updated_at;
            }

            return $rule;
        }, config('product_price.rules', []));
    }

    /** rule_key ใน tb_price_rule ที่เก็บตัวบวกของราคา DB (ใช้คอลัมน์ add) — 15/10/2569 */
    public const DB_ADD_KEYS = ['db_3_4' => 'db_3_4_add', 'db_1_2' => 'db_1_2_add'];

    /**
     * ตัวบวกของราคา DB 3-4 / 1-2 Kg. ที่ใช้จริง = ค่าที่ผู้ใช้แก้ใน tb_price_rule ทับค่าตั้งต้นใน config
     * คืน ['db_3_4' => float, 'db_1_2' => float]
     */
    public function dbAdds(): array
    {
        $overrides = $this->overrides();
        $out = [];

        foreach (self::DB_ADD_KEYS as $name => $key) {
            $out[$name] = isset($overrides[$key])
                ? (float) $overrides[$key]->add
                : (float) config('product_price.tier.' . $key, 0);
        }

        return $out;
    }

    /**
     * ค่าที่ผู้ใช้แก้ไว้ (rule_key => row) — อ่านครั้งเดียวต่อ request
     *
     * ถ้าอ่านตารางไม่ได้ (ยังไม่ได้ migrate) ให้ถือว่าไม่มีใครแก้ แล้วใช้ค่าตั้งต้นต่อ
     * — สำคัญกว่าการโยน error ทิ้ง เพราะหน้าค้นหาราคาต้องใช้งานได้เสมอ
     */
    private function overrides(): array
    {
        if ($this->overrides !== null) {
            return $this->overrides;
        }

        try {
            $this->overrides = PriceRule::all()->keyBy('rule_key')->all();
        } catch (\Throwable $e) {
            $this->overrides = [];
        }

        return $this->overrides;
    }

    /**
     * จับคู่ PdCode กับเงื่อนไขใน config — เข้าได้แถวไหนก็เอาแถวที่เจาะจงที่สุด
     *
     * แถวที่มี suffix_pos = ตัวลงท้ายต้องเริ่มที่ตัวที่ N พอดี (ดู matchesSuffixAt)
     *
     * ความเจาะจง: มี suffix (+100) > prefix ยาว (+ความยาว)
     * เช่น 219E649TR เข้าทั้ง "21" และ "2 ลงท้าย TR" → ใช้แบบหลัง
     *      1500102   เข้าทั้ง "1" และ "15"          → ใช้ "15"
     *
     * แถวที่มี price_over / price_upto = ใช้ได้เฉพาะราคาทุนในช่วงนั้น (12/10/2569)
     * — ไม่ส่งราคาทุนมา ($base = null) แถวพวกนี้จะไม่ถูกเลือก
     */
    public function match(string $code, ?float $base = null): ?array
    {
        $code = strtoupper(trim($code));
        $best = null;
        $bestScore = -1;

        foreach ($this->rules() as $rule) {
            $prefix = $this->matchedPrefix($code, $rule['prefix'] ?? []);
            if ($prefix === null) {
                continue;
            }

            if (!$this->matchesPriceRange($rule, $base)) {
                continue;
            }

            $suffixes = $rule['suffix'] ?? [];
            $suffixPos = $rule['suffix_pos'] ?? null;

            if ($suffixes) {
                $ok = $suffixPos
                    ? $this->matchesSuffixAt($code, $suffixes, (int) $suffixPos)
                    : $this->matchesSuffix($code, $suffixes);

                if (!$ok) {
                    continue;
                }
            }

            $score = strlen($prefix) + ($suffixes ? 100 : 0);
            if ($score > $bestScore) {
                $best = $rule;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * ราคาทุนอยู่ในช่วงของแถวนี้ไหม — price_over = ต้องมากกว่า · price_upto = ต้องไม่เกิน
     * แถวที่ไม่ได้กำหนดช่วง = ผ่านเสมอ
     */
    private function matchesPriceRange(array $rule, ?float $base): bool
    {
        $over = $rule['price_over'] ?? null;
        $upto = $rule['price_upto'] ?? null;

        if ($over === null && $upto === null) {
            return true;
        }

        if ($base === null) {
            return false;
        }

        return ($over === null || $base > $over) && ($upto === null || $base <= $upto);
    }

    /** คืน prefix ที่ยาวที่สุดในกลุ่มนี้ที่ตรงกับรหัส (ไม่ตรงเลย = null) */
    private function matchedPrefix(string $code, array $prefixes): ?string
    {
        $found = null;
        foreach ($prefixes as $p) {
            $p = strtoupper($p);
            if (str_starts_with($code, $p) && ($found === null || strlen($p) > strlen($found))) {
                $found = $p;
            }
        }

        return $found;
    }

    /**
     * รหัสลงท้ายด้วยตัวใดตัวหนึ่งในรายการไหม
     *
     * รหัสที่มีขีด (-) ให้เทียบกับ "ท่อนหลังขีดสุดท้าย" ทั้งก้อนเท่านั้น
     * ไม่งั้นรหัสอย่าง XX09113A-BLK จะไปเข้าเงื่อนไข "ลงท้าย K" เพราะบังเอิญจบด้วยตัว K
     */
    private function matchesSuffix(string $code, array $suffixes): bool
    {
        $hasDash = str_contains($code, '-');
        $tail    = $hasDash ? substr($code, strrpos($code, '-') + 1) : $code;

        foreach ($suffixes as $s) {
            $s = strtoupper($s);
            if ($hasDash ? $tail === $s : str_ends_with($tail, $s)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ตัวลงท้ายต้องเริ่มที่ "ตัวที่ N" ของรหัสพอดี (นับจาก 1) — ใช้กับ suffix_pos ใน config
     *
     * เงื่อนไข "MB ตัวที่ 8 ลงท้ายด้วย P, PC, K, J" (10/08/2569)
     *   MB1B040K   ตัวที่ 8 เป็นต้นไป = "K"   → เข้า
     *   MB1B190AP  ตัวที่ 8 เป็นต้นไป = "AP"  → ไม่เข้า (P อยู่หลักที่ 9)
     *   MB1B192EYP ตัวที่ 8 เป็นต้นไป = "EYP" → ไม่เข้า
     */
    private function matchesSuffixAt(string $code, array $suffixes, int $pos): bool
    {
        $tail = substr($code, $pos - 1);

        if ($tail === '' || $tail === false) {
            return false;
        }

        foreach ($suffixes as $s) {
            if ($tail === strtoupper($s)) {
                return true;
            }
        }

        return false;
    }

    private function fail(string $code, ?float $base, string $reason, ?array $rule = null): array
    {
        return [
            'found'      => $base !== null,
            'code'       => $code,
            'base_price' => $base !== null ? round($base, 2) : null,
            'rule'       => $rule,
            'prices'     => null,
            'reason'     => $reason,
        ];
    }
}
