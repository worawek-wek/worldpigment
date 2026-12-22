<?php

namespace App\Services;

use App\Models\WhItem;
use Illuminate\Support\Facades\DB;

/**
 * ใบสั่งซื้อ (morder / suborder) ในมุมของคลัง — 22/12/2569 · อ่านอย่างเดียว ไม่เขียนกลับไปที่ใบสั่งซื้อ
 * ใช้ร่วมโดยหน้าจองสินค้าและจ่ายสินค้าออก
 */
class WhOrder
{
    /** ผลค้นหาแบบ select2 · ไม่พิมพ์ = ใบที่ยังมีรายการไม่ได้ส่ง (DVDate ว่าง) */
    public static function search(string $s, int $page): array
    {
        $like = '%' . addcslashes($s, '\\%_') . '%';
        $rows = DB::table('morder as m')
            ->when($s === '', fn ($q) => $q->whereExists(fn ($e) => $e->from('suborder as s')->whereColumn('s.Orderno', 'm.Orderno')->whereNull('s.DVDate')))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where('m.Orderno', 'like', $like)->orWhere('m.Custname', 'like', $like)->orWhere('m.Custno', 'like', $like)
                ->orWhere('m.PO', 'like', $like)->orWhereIn('m.Orderno', DB::table('suborder')->where('Itemno', 'like', $like)->distinct()->limit(500)->pluck('Orderno'))))
            ->orderByDesc('m.Mdate')->skip(($page - 1) * 30)->take(31)->get(['m.Orderno', 'm.Custname', 'm.Custno']);

        return [
            'results' => $rows->take(30)->map(fn ($r) => ['id' => $r->Orderno, 'text' => $r->Orderno . ' · ' . ($r->Custname ?: $r->Custno)])->values(),
            'pagination' => ['more' => $rows->count() > 30],
        ];
    }

    public static function find(string $orderno): ?object
    {
        return $orderno === '' ? null : DB::table('morder')->where('Orderno', $orderno)
            ->first(['Orderno', 'Custno', 'Custname', 'PO', 'DVpoint', 'appv', 'Company']);
    }

    /** ข้อมูลหัวใบ + รายการ พร้อมยอดจ่ายแล้ว / จองค้าง / สต๊อกที่หยิบได้ ให้ฟอร์มจองและจ่าย */
    public static function detail(object $order): array
    {
        $lines = DB::table('suborder')->where('Orderno', $order->Orderno)->orderBy('Runno')->get(['Runno', 'Itemno', 'prodname', 'Lotno', 'Stock', 'Production', 'senddate', 'DVDate', 'outno']);
        $items = WhItem::with('unit')->whereIn('code', $lines->map(fn ($l) => trim((string) $l->Itemno))->filter()->unique())->get()->keyBy(fn ($i) => '#' . mb_strtoupper($i->code));
        $shipped = DB::table('tb_wh_doc_line as l')->join('tb_wh_doc as d', 'd.id', '=', 'l.doc_id')->where('d.orderno', $order->Orderno)->where('d.status', 'posted')
            ->groupBy('l.order_line')->selectRaw('l.order_line, SUM(l.qty) q')->pluck('q', 'order_line');
        $reserved = DB::table('tb_wh_reservation')->where('orderno', $order->Orderno)->groupBy('order_line')->selectRaw('order_line, SUM(' . WhReserve::OPEN_SQL . ') q')->pluck('q', 'order_line');
        $stock = $items->mapWithKeys(fn ($i, $k) => [$k => [WhReserve::available($i->id, $order->Orderno), WhReserve::available($i->id)]]);

        return [
            'order' => ['no' => $order->Orderno, 'cust' => trim($order->Custno . ' ' . $order->Custname), 'po' => $order->PO, 'dv' => $order->DVpoint, 'approved' => (int) $order->appv !== 0],
            'lines' => $lines->filter(fn ($l) => trim((string) $l->Itemno) !== '')->map(function ($l) use ($items, $shipped, $reserved, $stock) {
                $k = '#' . mb_strtoupper(trim($l->Itemno));
                $item = $items[$k] ?? null;

                return [
                    'runno' => $l->Runno, 'code' => trim($l->Itemno), 'name' => $l->prodname, 'lot' => $l->Lotno, 'ordered' => (float) $l->Stock + (float) $l->Production,
                    'due' => $l->senddate ? date('d/m/Y', strtotime($l->senddate)) : null, 'sent' => $l->DVDate ? date('d/m/Y', strtotime($l->DVDate)) . ($l->outno ? ' ใบส่ง ' . $l->outno : '') : null,
                    'shipped' => (float) ($shipped[$l->Runno] ?? 0), 'reserved' => (float) ($reserved[$l->Runno] ?? 0),
                    'item_id' => $item?->id, 'unit' => $item?->unit?->name,
                    'pick' => $item ? $stock[$k][0] : [],   // หยิบจ่ายได้ (รวมที่จองให้ใบนี้)
                    'free' => $item ? $stock[$k][1] : [],   // จองเพิ่มได้
                ];
            })->values(),
        ];
    }

    /** เงื่อนไข SQL: รายการในใบสั่งซื้อ (alias s) ที่หน้า Order ยังไม่ได้กรอกเลขที่ใบส่ง / วันที่ลูกค้าได้รับ */
    public const NOT_FILLED_SQL = "(s.outno IS NULL OR TRIM(s.outno) = '' OR s.DVDate IS NULL)";

    /** รายการใบสั่งซื้อที่ใบจ่ายนี้จ่ายไป พร้อมค่าปัจจุบันในหน้า Order — ใช้แสดงคำแนะนำเท่านั้น */
    public static function deliveryFields(int $docId, string $orderno)
    {
        $runnos = DB::table('tb_wh_doc_line')->where('doc_id', $docId)->whereNotNull('order_line')->distinct()->pluck('order_line');

        return DB::table('suborder as s')->where('s.Orderno', $orderno)->whereIn('s.Runno', $runnos)->orderBy('s.Runno')
            ->selectRaw('s.Itemno, s.Lotno, s.outno, s.DVDate, ' . self::NOT_FILLED_SQL . ' as missing')->get();
    }

    /**
     * ตรวจรายการที่ส่งมาจากฟอร์มจอง / จ่าย — รหัสสินค้ายึดตามใบสั่งซื้อ ไม่เชื่อค่าจากจอ
     * @return array{0: array, 1: ?string, 2: ?int} [รายการ, ข้อความผิดพลาด, แถวที่ผิด]
     */
    public static function parseLines(object $order, $json): array
    {
        $rows = json_decode((string) $json, true);
        if (!is_array($rows) || !$rows) {
            return [[], 'ยังไม่ได้ใส่จำนวน', null];
        }
        $src = DB::table('suborder')->where('Orderno', $order->Orderno)->pluck('Itemno', 'Runno');
        $items = WhItem::with('unit')->whereIn('code', $src->map(fn ($c) => trim((string) $c)))->get()->keyBy(fn ($i) => '#' . mb_strtoupper($i->code));

        $lines = [];
        foreach (array_values($rows) as $n => $r) {
            $runno = (int) ($r['order_line'] ?? 0);
            $qty = str_replace(',', '', trim((string) ($r['qty'] ?? '')));
            $item = $items['#' . mb_strtoupper(trim((string) ($src[$runno] ?? '')))] ?? null;
            $error = match (true) {
                !isset($src[$runno]) => 'ไม่พบรายการนี้ในใบสั่งซื้อ',
                !$item => $src[$runno] . ' ยังไม่มีในทะเบียนสินค้า',
                !is_numeric($qty) || $qty <= 0 || $qty > 99999999999 => 'จำนวนต้องมากกว่า 0',
                abs(round((float) $qty, (int) $item->unit?->decimals) - (float) $qty) > 1e-7 => 'หน่วย ' . $item->unit?->name . ' ใส่ทศนิยมได้ ' . (int) $item->unit?->decimals . ' ตำแหน่ง',
                default => null,
            };
            if ($error) {
                return [[], 'รายการที่ ' . ($n + 1) . ': ' . $error, $n];
            }
            $lines[] = ['order_line' => $runno, 'item_id' => $item->id, 'qty' => (float) $qty, 'warehouse_id' => (int) ($r['warehouse_id'] ?? 0),
                'lot' => is_array($r['lot'] ?? null) ? [$r['lot'][0] ?? null, $r['lot'][1] ?? null] : null];
        }

        return [$lines, null, null];
    }
}
