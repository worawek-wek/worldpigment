<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\WhDoc;
use App\Models\WhMovementType;
use App\Services\WhStock;
use App\Services\WhStockException;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Yajra\DataTables\Facades\DataTables;

/** ส่วนที่หน้าเอกสารคลังทุกหน้า (รับ / เบิก / คืน) ใช้ร่วมกัน: รายการเอกสาร / รายละเอียด / ยกเลิก (22/12/2569) · view = warehouse/_doc-list(-js) */
abstract class WhDocController extends Controller
{
    /** คำนำหน้าเลขเอกสารของหน้านี้ (tb_wh_doc.doc_group) */
    abstract protected function docGroup(): string;

    /** ถ้อยคำบนหน้ารายการ / รายละเอียด (ส่งเข้า view เป็น $labels) */
    protected function labels(): array
    {
        return ['posted' => 'รับเข้าแล้ว', 'date' => 'วันที่รับ', 'void' => 'ระบบจะตัดยอดที่รับเข้าใบนี้ออกจากสต๊อก กู้คืนไม่ได้'];
    }

    /** ข้อมูลเพิ่มของหน้ารายละเอียด (ส่งเข้า view) */
    protected function showData(WhDoc $doc): array
    {
        return [];
    }

    /** คอลัมน์หัวเอกสารที่ช่องค้นหาค้น + นิพจน์ของคอลัมน์ "อ้างอิง" */
    protected function searchCols(): array
    {
        return ['d.doc_no', 'd.ref_no', 'd.remark'];
    }

    protected function refSql(): string
    {
        return 'd.ref_no';
    }

    /** SQL จำนวนรายการที่ต้องเตือนต่อเอกสาร (อ้าง d.*) + ข้อความเตือนใต้สถานะ — null = หน้านี้ไม่มี */
    protected function warnSql(): ?string
    {
        return null;
    }

    protected const WARN_TEXT = '';

    public function datatable(Request $request)
    {
        $q = DB::table('tb_wh_doc as d')
            ->leftJoin('tb_wh_movement_type as t', 't.code', '=', 'd.movement_code')
            ->where('d.doc_group', $this->docGroup())
            ->select('d.id', 'd.doc_no', 'd.doc_date', 'd.remark', 'd.status', 'd.created_by_name', 't.name as type_name')
            ->selectRaw($this->refSql() . ' as ref_no')
            ->selectRaw('(SELECT COUNT(*) FROM tb_wh_doc_line l WHERE l.doc_id = d.id) as line_count')
            ->selectRaw('(SELECT SUM(l.amount) FROM tb_wh_doc_line l WHERE l.doc_id = d.id) as amount');

        if ($warn = $this->warnSql()) {
            $q->selectRaw($warn . ' as warn_count');
        }

        if ($s = trim((string) $request->search)) {
            $like = '%' . addcslashes($s, '\\%_') . '%';
            $q->where(fn ($w) => $w->whereExists(fn ($e) => $e->from('tb_wh_doc_line as l')->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')
                    ->whereColumn('l.doc_id', 'd.id')
                    ->where(fn ($x) => $x->where('i.code', 'like', $like)->orWhere('l.lot_no', 'like', $like)->orWhere('l.ref_no', 'like', $like)))
                ->when(true, function ($x) use ($like) {
                    foreach ($this->searchCols() as $col) {
                        $x->orWhere($col, 'like', $like);
                    }
                }));
        }
        if ($request->movement_code) {
            $q->where('d.movement_code', $request->movement_code);
        }
        if (in_array($request->status, [WhDoc::POSTED, WhDoc::VOID], true)) {
            $q->where('d.status', $request->status);
        }
        if ($from = self::ymd($request->date_from)) {
            $q->where('d.doc_date', '>=', $from);
        }
        if ($to = self::ymd($request->date_to)) {
            $q->where('d.doc_date', '<=', $to);
        }
        if (empty($request->order)) {
            $q->orderByDesc('d.id');
        }

        return DataTables::of($q)
            ->editColumn('doc_date', fn ($r) => Carbon::parse($r->doc_date)->format('d/m/Y'))
            ->editColumn('amount', fn ($r) => number_format((float) $r->amount, 2))
            ->editColumn('ref_no', fn ($r) => $r->ref_no ?: '-')
            ->addColumn('status_label', fn ($r) => $r->status === WhDoc::VOID
                ? '<span class="badge bg-label-danger">ยกเลิก</span>' : '<span class="badge bg-label-success">' . $this->labels()['posted'] . '</span>'
                    . (($r->warn_count ?? 0) > 0 ? '<div class="small text-warning mt-1">' . static::WARN_TEXT . '</div>' : ''))
            ->addColumn('btnaction', fn ($r) => '<button type="button" class="btn btn-sm btn-icon btn-label-info btn_view" data-id="' . $r->id . '" title="ดูรายละเอียด"><i class="ti ti-eye ti-sm"></i></button>')
            ->rawColumns(['status_label', 'btnaction'])->make(true);
    }

    public function show(Request $request)
    {
        $doc = WhDoc::where('doc_group', $this->docGroup())->find((int) $request->id);
        if (!$doc) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบเอกสาร'], 404);
        }

        $lines = DB::table('tb_wh_doc_line as l')
            ->join('tb_wh_item as i', 'i.id', '=', 'l.item_id')
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'l.warehouse_id')
            ->leftJoin('tb_wh_location as c', 'c.id', '=', 'l.location_id')
            ->where('l.doc_id', $doc->id)->orderBy('l.line_no')
            ->get(['l.*', 'i.code', 'i.name', 'u.name as unit_name', 'w.code as wh_code', 'c.code as loc_code']);

        return response()->json(['status' => 200, 'data' => view('warehouse._doc-show', [
            'doc' => $doc, 'lines' => $lines, 'type' => WhMovementType::where('code', $doc->movement_code)->value('name'), 'labels' => $this->labels(),
        ] + $this->showData($doc))->render()]);
    }

    public function void(Request $request)
    {
        $reason = trim((string) $request->reason);
        if ($reason === '' || mb_strlen($reason) > 255) {
            return response()->json(['status' => 422, 'message' => 'กรุณาระบุเหตุผลที่ยกเลิก (ไม่เกิน 255 ตัวอักษร)']);
        }
        try {
            $doc = WhStock::void((int) $request->id, $reason, $this->docGroup());
        } catch (WhStockException $e) {
            return response()->json(['status' => 422, 'message' => $e->getMessage()]);
        }

        return response()->json(['status' => 200, 'message' => 'ยกเลิก ' . $doc->doc_no . ' แล้ว']);
    }

    /**
     * บันทึกเอกสาร + แปลงผลเป็น JSON · $make(request_key) คืน WhDoc
     * กดบันทึกซ้ำ (request_key เดิม) = ตอบเลขที่ของใบแรก ไม่สร้างใบใหม่
     */
    protected function post(Request $request, callable $make, string $done)
    {
        $key = mb_substr((string) $request->request_key, 0, 40) ?: null;
        try {
            $doc = $make($key);
        } catch (WhStockException | QueryException $e) {
            if ($key && ($doc = WhDoc::where('request_key', $key)->first())) {
                return response()->json(['status' => 200, 'message' => 'บันทึกแล้ว เลขที่ ' . $doc->doc_no]);
            }
            if ($e instanceof QueryException) {
                throw $e;
            }

            return response()->json(['status' => 422, 'message' => $e->getMessage()]);
        }

        return response()->json(['status' => 200, 'message' => $done . ' เลขที่ ' . $doc->doc_no]);
    }

    /** รายการที่ตัดจริงของเอกสาร (Lot ตาม FIFO) */
    protected function moves(WhDoc $doc)
    {
        return DB::table('tb_wh_movement as m')->join('tb_wh_lot as l', 'l.id', '=', 'm.lot_id')->join('tb_wh_item as i', 'i.id', '=', 'm.item_id')
            ->leftJoin('tb_wh_unit as u', 'u.id', '=', 'i.unit_id')
            ->leftJoin('tb_wh_doc_line as n', 'n.id', '=', 'm.doc_line_id')->leftJoin('tb_wh_warehouse as w', 'w.id', '=', 'm.warehouse_id')
            ->leftJoin('tb_wh_location as c', 'c.id', '=', 'm.location_id')
            ->where('m.doc_id', $doc->id)->where('m.is_void', 'N')->orderBy('m.id')
            ->get(['m.qty', 'm.unit_cost', 'n.line_no', 'i.code', 'i.name', 'u.name as unit_name', 'l.lot_no', 'l.grade', 'l.received_date', 'l.bag_weight', 'w.code as wh_code', 'c.code as loc_code']);
    }

    /** ใบเบิก / ใบจ่าย A4 — ไม่พิมพ์ต้นทุน (ใบนี้ออกจากคลังไปกับของ) */
    protected function slip(WhDoc $doc, string $title, array $info, array $signs)
    {
        $pdf = new Mpdf(['mode' => 'utf-8', 'format' => 'A4', 'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14]);
        $pdf->autoScriptToLang = true;
        $pdf->autoLangToFont = true;
        $pdf->SetTitle($title . ' ' . $doc->doc_no);
        $pdf->WriteHTML(view('warehouse._slip-pdf', compact('doc', 'title', 'info', 'signs') + ['moves' => $this->moves($doc)])->render());

        return response($pdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $doc->doc_no . '.pdf"']);
    }

    /** วันที่เอกสาร d/m/Y → [Y-m-d, null] หรือ [null, ข้อความผิดพลาด] */
    protected function docDate($v): array
    {
        $date = self::ymd($v);
        if (!$date) {
            return [null, 'วันที่ไม่ถูกต้อง'];
        }

        return $date > now()->toDateString() ? [null, 'ใส่วันที่ในอนาคตไม่ได้'] : [$date, null];
    }

    /** d/m/Y หรือ Y-m-d → Y-m-d (ไม่ถูกต้อง = null) */
    public static function ymd($v): ?string
    {
        $v = trim((string) $v);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
