<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\WarehouseController;
use App\Models\WhDoc;
use App\Models\WhWarehouse;
use App\Services\WhOrder;
use App\Services\WhStock;
use App\Support\LegacyCharset;
use Illuminate\Http\Request;

/**
 * จอง / เบิก / จ่าย → จ่ายสินค้าออก (22/12/2569)
 * 1 ใบ = 1 ใบสั่งซื้อ จ่ายได้หลายใบต่อใบสั่งซื้อ · ใช้ของที่จองไว้ให้ใบนั้นก่อน แล้วจึงตัดจากของว่างตาม FIFO
 * ⚠ ไม่เขียนเลขที่ใบส่ง / วันที่ลูกค้าได้รับ กลับไปที่ใบสั่งซื้อ (suborder.outno / DVDate ยังคีย์ในหน้า Order)
 */
class WhDispatchController extends WhDocController
{
    protected function docGroup(): string
    {
        return 'DP';
    }

    protected function labels(): array
    {
        return ['posted' => 'จ่ายแล้ว', 'date' => 'วันที่จ่าย', 'void' => 'ระบบจะคืนของในใบนี้กลับเข้าสต๊อกจุดเดิม และคืนยอดจองเดิม กู้คืนไม่ได้'];
    }

    protected function searchCols(): array
    {
        return array_merge(parent::searchCols(), ['d.orderno']);
    }

    protected function refSql(): string
    {
        return "CONCAT_WS(' · ', d.orderno, d.ref_no)";
    }

    protected const WARN_TEXT = 'ยังไม่ได้กรอกในหน้า Order';

    protected function warnSql(): ?string
    {
        return "IF(d.status = 'posted', (SELECT COUNT(DISTINCT s.Runno) FROM tb_wh_doc_line n JOIN suborder s ON s.Runno = n.order_line AND s.Orderno = " . LegacyCharset::sql('d.orderno')
            . ' WHERE n.doc_id = d.id AND ' . WhOrder::NOT_FILLED_SQL . '), 0)';
    }

    public function index()
    {
        return view('warehouse.dispatch.index', [
            'page' => WarehouseController::PAGES['dispatch'], 'labels' => $this->labels(), 'warehouses' => WhWarehouse::activeOptions(),
        ]);
    }

    public function orders(Request $request)
    {
        return response()->json(WhOrder::search(trim((string) $request->q), max(1, (int) $request->page)));
    }

    public function order(Request $request)
    {
        $order = WhOrder::find(trim((string) $request->id));

        return $order ? response()->json(WhOrder::detail($order)) : response()->json(['message' => 'ไม่พบใบสั่งซื้อ'], 404);
    }

    public function store(Request $request)
    {
        $fail = fn ($m, $row = null) => response()->json(['status' => 422, 'message' => $m, 'row' => $row]);

        [$date, $error] = $this->docDate($request->doc_date);
        if ($error) {
            return $fail($error);
        }
        $order = WhOrder::find(trim((string) $request->orderno));
        if (!$order) {
            return $fail('กรุณาเลือกใบสั่งซื้อ');
        }
        $ref = trim((string) $request->ref_no);
        $remark = trim((string) $request->remark);
        if (mb_strlen($ref) > 50 || mb_strlen($remark) > 255) {
            return $fail('เลขที่ใบส่งยาวได้ 50 ตัว หมายเหตุยาวได้ 255 ตัว');
        }
        [$lines, $error, $row] = WhOrder::parseLines($order, $request->lines);
        if ($error) {
            return $fail($error, $row);
        }
        $warehouses = WhWarehouse::where('is_active', 'Y')->pluck('id')->flip();
        foreach ($lines as $n => $l) {
            if (!isset($warehouses[$l['warehouse_id']])) {
                return $fail('รายการที่ ' . ($n + 1) . ': กรุณาเลือกคลัง', $n);
            }
        }

        return $this->post($request, fn ($key) => WhStock::issue([
            'doc_group' => $this->docGroup(), 'movement_code' => 'DISPATCH', 'doc_date' => $date, 'orderno' => $order->Orderno,
            'ref_no' => $ref ?: null, 'remark' => $remark ?: null, 'request_key' => $key,
        ], array_map(fn ($l) => $l + ['any_lot' => $l['lot'] === null, 'lot_no' => $l['lot'][0] ?? null, 'grade' => $l['lot'][1] ?? null, 'remark' => null], $lines)), 'จ่ายสินค้าเรียบร้อย');
    }

    protected function showData(WhDoc $doc): array
    {
        return ['order' => WhOrder::find((string) $doc->orderno), 'printUrl' => route('warehouse.dispatch.pdf', ['id' => $doc->id]), 'moves' => $this->moves($doc),
            'orderFields' => $doc->status === WhDoc::POSTED ? WhOrder::deliveryFields($doc->id, (string) $doc->orderno) : collect()];
    }

    public function pdf(Request $request)
    {
        $doc = WhDoc::where('doc_group', $this->docGroup())->findOrFail((int) $request->id);
        $o = WhOrder::find((string) $doc->orderno);

        return $this->slip($doc, 'ใบจ่ายสินค้าออกจากคลัง', [
            'ใบสั่งซื้อ' => $doc->orderno, 'ลูกค้า' => $o ? trim($o->Custno . ' ' . $o->Custname) : null, 'ส่งที่' => $o?->DVpoint, 'PO' => $o?->PO, 'เลขที่ใบส่ง' => $doc->ref_no,
        ], ['ผู้จ่าย', 'ผู้ตรวจ', 'ผู้รับ']);
    }
}
