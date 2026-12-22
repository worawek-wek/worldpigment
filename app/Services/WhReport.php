<?php

namespace App\Services;

use App\Models\WhItem;
use App\Support\LegacyCharset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * รายงานคลังสินค้า (22/12/2569) — อ่านอย่างเดียว · ใช้ชุดคอลัมน์เดียวกันทั้งบนจอ / Excel / PDF
 * คอลัมน์: [ป้าย, ชื่อฟิลด์, ชนิด text|date|int|qty|cost|money] — money รวมยอดท้ายรายงานให้ (จำนวนไม่รวม เพราะหน่วยต่างกัน)
 */
class WhReport
{
    /** ชนิดรายงาน: ชื่อ + ตัวกรองที่ใช้ */
    public const TYPES = [
        'summary'  => ['สรุปรับจ่ายตามช่วงวันที่', ['date', 'wh', 'type', 'q']],
        'usage'    => ['วัตถุดิบที่ใช้ต่องานผลิต', ['date', 'wh', 'type', 'q']],
        'aging'    => ['สินค้าค้างนาน', ['wh', 'type', 'q', 'days']],
        'dispatch' => ['การจ่ายสินค้าตามลูกค้า', ['date', 'wh', 'type', 'q']],
    ];

    /** @return array{cols: array, rows: \Illuminate\Support\Collection, sub: string} */
    public static function build(string $type, Request $r, string $from, string $to): array
    {
        $f = ['from' => $from, 'to' => $to, 'wh' => (int) $r->warehouse_id, 'type' => isset(WhItem::TYPES[$r->item_type]) ? $r->item_type : null, 'q' => trim((string) $r->q), 'days' => max(0, (int) $r->days)];
        $out = self::$type($f);

        $sub = in_array('date', self::TYPES[$type][1], true) ? date('d/m/Y', strtotime($from)) . ' - ' . date('d/m/Y', strtotime($to)) : 'ณ วันที่ ' . now()->format('d/m/Y') . ($f['days'] ? ' · ค้างตั้งแต่ ' . $f['days'] . ' วัน' : '');
        if ($f['wh']) {
            $sub .= ' · คลัง ' . DB::table('tb_wh_warehouse')->where('id', $f['wh'])->value('code');
        }
        $sub .= ($f['type'] ? ' · ' . WhItem::TYPES[$f['type']] : '') . ($f['q'] !== '' ? ' · ค้นหา "' . $f['q'] . '"' : '');

        return $out + ['sub' => $sub];
    }

    private static function like(string $q): string
    {
        return '%' . addcslashes($q, '\\%_') . '%';
    }

    private static function summary(array $f): array
    {
        $rows = WhPeriod::range($f['from'], $f['to'], $f['wh'], $f['type']);
        if ($f['q'] !== '') {
            $rows = $rows->filter(fn ($r) => mb_stripos($r->code . ' ' . $r->name, $f['q']) !== false)->values();
        }
        $cols = [['รหัส', 'code', 'text'], ['ชื่อ', 'name', 'text'], ['หน่วย', 'unit', 'text'], ['ยกมา', 'open_qty', 'qty'], ['มูลค่ายกมา', 'open_amount', 'money'],
            ['รับ', 'in_qty', 'qty'], ['มูลค่ารับ', 'in_amount', 'money'], ['จ่าย', 'out_qty', 'qty'], ['มูลค่าจ่าย', 'out_amount', 'money']];
        if ($f['wh']) {   // ดูทุกคลังรวมกัน การย้ายหักกันเองเป็น 0
            array_push($cols, ['ย้ายเข้า-ออกสุทธิ', 'move_qty', 'qty'], ['มูลค่าย้าย', 'move_amount', 'money']);
        }
        array_push($cols, ['คงเหลือ', 'close_qty', 'qty'], ['มูลค่าคงเหลือ', 'close_amount', 'money']);

        return ['cols' => $cols, 'rows' => $rows];
    }

    /** รายการเคลื่อนไหวของเอกสารที่ยังไม่ถูกยกเลิก ในช่วงวันที่ */
    private static function moves(array $f)
    {
        return DB::table('tb_wh_movement as m')->join('tb_wh_doc as d', 'd.id', '=', 'm.doc_id')->join('tb_wh_item as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')->where('d.status', 'posted')->whereBetween('d.doc_date', [$f['from'], $f['to']])
            ->when($f['wh'], fn ($q, $v) => $q->where('m.warehouse_id', $v))->when($f['type'], fn ($q, $v) => $q->where('i.item_type', $v));
    }

    private static function usage(array $f): array
    {
        $like = self::like($f['q']);
        $rows = self::moves($f)->whereIn('d.movement_code', ['ISSUE_PROD', 'RETURN_PROD'])
            ->leftJoin('tb_planning as p', 'p.id', '=', 'd.planning_id')
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('p.red_bill_code', 'like', $like)->orWhere('p.itemno', 'like', $like)->orWhere('p.lot', 'like', $like)->orWhere('i.code', 'like', $like)))
            ->groupBy('d.planning_id', 'p.red_bill_code', 'p.itemno', 'p.lot', 'p.weight', 'p.weight_produced', 'i.id', 'i.code', 'i.name', 'u.name')
            ->selectRaw("p.red_bill_code job, p.itemno product, p.lot, p.weight, p.weight_produced produced, i.code, i.name, u.name unit,
                SUM(IF(d.movement_code = 'ISSUE_PROD', -m.qty, 0)) issued, SUM(IF(d.movement_code = 'RETURN_PROD', m.qty, 0)) returned, -SUM(m.qty) used, -SUM(m.amount) amount")
            ->orderBy('p.red_bill_code')->orderBy('d.planning_id')->orderBy('i.code')->get();

        return ['rows' => $rows, 'cols' => [['เลขที่ใบเบิก', 'job', 'text'], ['สินค้าที่ผลิต', 'product', 'text'], ['Lot', 'lot', 'text'], ['น้ำหนัก TP', 'weight', 'qty'], ['ผลิตได้', 'produced', 'qty'],
            ['วัตถุดิบ', 'code', 'text'], ['ชื่อ', 'name', 'text'], ['เบิก', 'issued', 'qty'], ['คืน', 'returned', 'qty'], ['ใช้จริง', 'used', 'qty'], ['หน่วย', 'unit', 'text'], ['มูลค่าที่ใช้', 'amount', 'money']]];
    }

    private static function aging(array $f): array
    {
        $like = self::like($f['q']);
        $rows = DB::table('tb_wh_stock as s')->join('tb_wh_lot as l', 'l.id', '=', 's.lot_id')->join('tb_wh_item as i', 'i.id', '=', 's.item_id')->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 's.warehouse_id')->leftJoin('tb_wh_location as c', 'c.id', '=', 's.location_id')->where('s.qty', '>', 0)
            ->when($f['wh'], fn ($q, $v) => $q->where('s.warehouse_id', $v))->when($f['type'], fn ($q, $v) => $q->where('i.item_type', $v))
            ->when($f['days'], fn ($q, $v) => $q->where('l.received_date', '<=', now()->subDays($v)->toDateString()))
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('i.code', 'like', $like)->orWhere('i.name', 'like', $like)->orWhere('l.lot_no', 'like', $like)))
            ->selectRaw("i.code, i.name, l.lot_no lot, l.grade, w.code wh, c.code loc, l.received_date received, DATEDIFF(?, l.received_date) days,
                (SELECT MAX(d.doc_date) FROM tb_wh_movement m JOIN tb_wh_doc d ON d.id = m.doc_id WHERE m.lot_id = l.id AND d.status = 'posted' AND d.movement_code IN ('ISSUE_PROD', 'DISPATCH')) last_out,
                s.qty, u.name unit, l.unit_cost cost, s.qty * l.unit_cost amount", [now()->toDateString()])
            ->orderBy('l.received_date')->orderBy('i.code')->orderBy('l.id')->get();

        return ['rows' => $rows, 'cols' => [['รหัส', 'code', 'text'], ['ชื่อ', 'name', 'text'], ['Lot', 'lot', 'text'], ['เกรด', 'grade', 'text'], ['คลัง', 'wh', 'text'], ['จุดเก็บ', 'loc', 'text'], ['วันที่รับ', 'received', 'date'],
            ['อายุ (วัน)', 'days', 'int'], ['ใช้ล่าสุด', 'last_out', 'date'], ['คงเหลือ', 'qty', 'qty'], ['หน่วย', 'unit', 'text'], ['ต้นทุน/หน่วย', 'cost', 'cost'], ['มูลค่า', 'amount', 'money']]];
    }

    private static function dispatch(array $f): array
    {
        $like = self::like($f['q']);
        $rows = self::moves($f)->where('d.movement_code', 'DISPATCH')->join('tb_wh_lot as l', 'l.id', '=', 'm.lot_id')
            ->leftJoin('morder as o', 'o.Orderno', '=', LegacyCharset::col('d.orderno'))
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('o.Custname', 'like', $like)->orWhere('o.Custno', 'like', $like)->orWhere('d.orderno', 'like', $like)->orWhere('i.code', 'like', $like)->orWhere('l.lot_no', 'like', $like)))
            ->groupBy('d.id', 'd.doc_no', 'd.doc_date', 'd.ref_no', 'd.orderno', 'o.Custno', 'o.Custname', 'o.PO', 'i.id', 'i.code', 'i.name', 'u.name', 'l.lot_no', 'l.grade')
            ->selectRaw('o.Custno custno, o.Custname cust, d.orderno, o.PO po, d.doc_date, d.doc_no, d.ref_no, i.code, i.name, l.lot_no lot, l.grade, -SUM(m.qty) qty, u.name unit, -SUM(m.amount) amount')
            ->orderBy('o.Custno')->orderBy('d.doc_date')->orderBy('d.id')->orderBy('i.code')->get();

        return ['rows' => $rows, 'cols' => [['รหัสลูกค้า', 'custno', 'text'], ['ลูกค้า', 'cust', 'text'], ['ใบสั่งซื้อ', 'orderno', 'text'], ['PO', 'po', 'text'], ['วันที่จ่าย', 'doc_date', 'date'], ['เลขที่จ่าย', 'doc_no', 'text'], ['ใบส่ง', 'ref_no', 'text'],
            ['รหัส', 'code', 'text'], ['ชื่อ', 'name', 'text'], ['Lot', 'lot', 'text'], ['เกรด', 'grade', 'text'], ['จำนวน', 'qty', 'qty'], ['หน่วย', 'unit', 'text'], ['มูลค่าต้นทุน', 'amount', 'money']]];
    }

    /** ค่าที่แสดงบนจอ / PDF */
    public static function show($v, string $type): string
    {
        if ($v === null || $v === '') {
            return $type === 'text' ? '' : '-';
        }

        return match ($type) {
            'date' => date('d/m/Y', strtotime($v)), 'int' => number_format((float) $v), 'qty' => WhStock::num($v), 'cost', 'money' => number_format((float) $v, 2), default => (string) $v,
        };
    }

    public static function isNumber(string $type): bool
    {
        return in_array($type, ['int', 'qty', 'cost', 'money'], true);
    }

    /** แถวรวมท้ายรายงาน */
    public static function total(array $cols, $rows): object
    {
        $t = [$cols[0][1] => 'รวม'];
        foreach ($cols as $c) {
            if ($c[2] === 'money') {
                $t[$c[1]] = round($rows->sum($c[1]), 4);
            }
        }

        return (object) $t;
    }
}
