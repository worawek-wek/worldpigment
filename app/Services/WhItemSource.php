<?php

namespace App\Services;

use App\Models\WhItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * หารหัสสินค้า / วัตถุดิบจากตารางเดิม เพื่อดึงเข้าทะเบียนคลัง (tb_wh_item) — 22/12/2569
 * อ่านอย่างเดียว · เทียบรหัสแบบตัดช่องว่างและไม่สนตัวพิมพ์
 * ⚠ รหัสเป็นตัวเลขล้วนได้ (เช่น 1500105) — PHP แปลง key ของ array เป็น int ให้เอง ต้อง (string) ก่อนใช้
 */
class WhItemSource
{
    /** key ห้ามเปลี่ยน (เก็บลง tb_wh_item.source) */
    public const SOURCES = [
        'order'    => 'สินค้าในใบสั่งซื้อ',
        'planning' => 'สินค้าในแผนการผลิต',
        'products' => 'ข้อมูลสินค้า (เมนูข้อมูลสินค้า)',
        'formula'  => 'วัตถุดิบในสูตร ของสินค้าที่มีในใบสั่งซื้อ / แผนการผลิต',
        'pdprice'  => 'ตารางราคาทุน (ต้องระบุรหัสขึ้นต้น)',
    ];

    /** จำนวนสูงสุดที่แสดงต่อครั้ง */
    public const LIMIT = 5000;

    /**
     * รหัสที่ยังไม่อยู่ในทะเบียน
     * @return array{items: Collection, existing: int, total: int} items = [code, name, item_type, bag_weight, cost]
     */
    public static function candidates(string $source, string $prefix = ''): array
    {
        $codes = match ($source) {
            'order'    => self::typed(DB::table('suborder')->distinct()->pluck('Itemno'), 'FG'),
            'planning' => self::typed(DB::table('tb_planning')->distinct()->pluck('itemno'), 'FG'),
            'products' => self::typed(DB::table('tb_products')->pluck('product_code'), 'FG'),
            'formula'  => self::ingredients(),
            'pdprice'  => self::typed(
                DB::table('pdprice')->where('PdCode', 'like', self::escapeLike($prefix) . '%')->orderBy('PdCode')->pluck('PdCode'),
                'RM'
            ),
        };

        if ($prefix !== '') {
            $codes = $codes->filter(fn ($r) => stripos($r['code'], $prefix) === 0);
        }

        $have = WhItem::pluck('code')->mapWithKeys(fn ($c) => [self::key($c) => true]);
        $new = $codes->reject(fn ($r) => isset($have[self::key($r['code'])]))
            ->sortBy('code', SORT_NATURAL | SORT_FLAG_CASE)->values();

        return [
            'items'    => self::enrich($new->take(self::LIMIT)),
            'existing' => $codes->count() - $new->count(),
            'total'    => $new->count(),
        ];
    }

    /** ข้อมูลของรหัสเดียว ใช้เติมฟอร์มตอนเพิ่มเอง (ไม่พบในตารางเดิมเลย = found false) */
    public static function lookup(string $code): array
    {
        $r = self::enrich(collect([['code' => $code, 'item_type' => '']]))->first();
        $r['found'] = $r['cost'] !== null || $r['name'] !== $code || $r['bag_weight'] !== null;

        return $r;
    }

    /** ราคาทุนปัจจุบันจาก pdprice (null = ไม่มี) */
    public static function cost(string $code): ?float
    {
        $price = DB::table('pdprice')->where('PdCode', $code)->value('Price');

        return $price === null ? null : (float) $price;
    }

    private static function key($code): string
    {
        return mb_strtoupper(trim((string) $code));
    }

    private static function escapeLike(string $v): string
    {
        return addcslashes($v, '\\%_');
    }

    /** ตัดค่าว่าง / ซ้ำ / ยาวเกินคอลัมน์ แล้วใส่ประเภทที่แนะนำ */
    private static function typed(Collection $codes, string $type): Collection
    {
        return $codes->map(fn ($c) => trim((string) $c))
            ->filter(fn ($c) => $c !== '' && $c !== '-' && mb_strlen($c) <= 50)
            ->unique(fn ($c) => self::key($c))
            ->map(fn ($c) => ['code' => $c, 'item_type' => $type])
            ->values();
    }

    /**
     * ส่วนผสมทุกชั้นของสินค้าที่มีในใบสั่งซื้อ / แผนการผลิต จากตารางสูตร compo (PdCode → PdCodes)
     * ส่วนผสมที่มีสูตรของตัวเอง = กึ่งสำเร็จรูป (ไล่ต่อถึงวัตถุดิบข้างใน) · ไม่มีสูตร = วัตถุดิบ
     */
    private static function ingredients(): Collection
    {
        $formula = [];
        foreach (DB::table('compo')->select('PdCode', 'PdCodes')->distinct()->get() as $r) {
            $formula[self::key($r->PdCode)][] = trim((string) $r->PdCodes);
        }

        $queue = DB::table('suborder')->distinct()->pluck('Itemno')
            ->merge(DB::table('tb_planning')->distinct()->pluck('itemno'))
            ->map(fn ($c) => self::key($c))->filter()->unique()->values()->all();

        $found = [];
        while ($queue) {
            $next = [];
            foreach ($queue as $code) {
                foreach ($formula[$code] ?? [] as $ingredient) {
                    $k = self::key($ingredient);
                    if ($k === '' || isset($found[$k])) {
                        continue;
                    }
                    $found[$k] = ['code' => $ingredient, 'item_type' => isset($formula[$k]) ? 'SF' : 'RM'];
                    $next[] = $k;
                }
            }
            $queue = $next;
        }

        return collect(array_values($found));
    }

    /** เติมชื่อ (uprice.Label แถวล่าสุด) · น้ำหนักต่อถุง (tb_products.pack เช่น WPC/25) · ราคาทุน (pdprice) */
    private static function enrich(Collection $rows): Collection
    {
        $names = $weights = $costs = [];

        foreach ($rows->pluck('code')->map(fn ($c) => (string) $c)->chunk(1000) as $chunk) {
            $codes = $chunk->values()->all();

            // เรียงเก่า → ใหม่ ให้แถวล่าสุดทับ
            foreach (DB::table('uprice')->whereIn('ITEMNO', $codes)->where('Label', '<>', '')
                ->orderBy('DATE')->orderBy('id')->get(['ITEMNO', 'Label']) as $r) {
                $names[self::key($r->ITEMNO)] = trim($r->Label);
            }
            foreach (DB::table('tb_products')->whereIn('product_code', $codes)->get(['product_code', 'pack']) as $r) {
                // รับเฉพาะรูปแบบเดียวชัดเจน เช่น "WPC/25" (มี 2 แบบในช่องเดียว = ไม่เดา)
                if (preg_match('#^[^/\s]+/(\d+(?:\.\d+)?)$#', trim((string) $r->pack), $m)) {
                    $weights[self::key($r->product_code)] = (float) $m[1];
                }
            }
            foreach (DB::table('pdprice')->whereIn('PdCode', $codes)->get(['PdCode', 'Price']) as $r) {
                $costs[self::key($r->PdCode)] = $r->Price === null ? null : (float) $r->Price;
            }
        }

        return $rows->map(function ($r) use ($names, $weights, $costs) {
            $k = self::key($r['code']);

            return $r + [
                'name'       => ($names[$k] ?? '') ?: $r['code'],
                'bag_weight' => $weights[$k] ?? null,
                'cost'       => $costs[$k] ?? null,
            ];
        })->values();
    }
}
