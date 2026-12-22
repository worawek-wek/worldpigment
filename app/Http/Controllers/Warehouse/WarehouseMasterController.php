<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WarehouseController;
use App\Services\AccessControl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Yajra\DataTables\Facades\DataTables;

/**
 * โครงกลางของหน้า master ใน "ตั้งค่าคลังสินค้า" (21/12/2569)
 * หน้ารายการ (DataTables serverSide) + modal ฟอร์ม + สลับสถานะ + ลบ — แพทเทิร์นเดียวกับ QcStatusController
 *
 * แต่ละหน้าสืบทอดแล้วกำหนด: slug / model / คอลัมน์ตาราง / ฟอร์ม / กฎตรวจ / ค่าที่บันทึก
 * route ชื่อ warehouse.<slug>.{index,datatable,edit,store,delete,toggle-status} (routes/warehouse.php)
 * แถวที่ is_system = 'Y' (ถ้าตารางมีคอลัมน์นี้) ห้ามลบ และห้ามปิดใช้งาน
 */
abstract class WarehouseMasterController extends Controller
{
    /** ตารางมีคอลัมน์ sort (ช่อง "ลำดับ" ในฟอร์ม) ไหม */
    protected bool $hasSort = true;

    /** slug ใน WarehouseController::PAGES (= ส่วนกลางของชื่อ route) */
    abstract protected function slug(): string;

    /** class ของ Model */
    abstract protected function modelClass(): string;

    /** คอลัมน์ตาราง: [data, name (คอลัมน์ DB ที่ใช้ sort), หัวคอลัมน์, class, orderable] */
    abstract protected function columns(): array;

    /** คอลัมน์ที่ช่องค้นหาค้น LIKE */
    abstract protected function searchColumns(): array;

    /** view ฟอร์ม (โหลดเข้า modal) */
    abstract protected function formView(): string;

    /** [rules, messages] ของ Validator */
    abstract protected function rules(Request $request, ?Model $item): array;

    /** ค่าที่จะบันทึก (ไม่รวม sort / is_active / created_by / updated_by — base จัดการให้) */
    abstract protected function payload(Request $request, ?Model $item): array;

    /** query ตั้งต้นของตาราง */
    protected function baseQuery(): Builder
    {
        return ($this->modelClass())::query();
    }

    /** ลำดับเริ่มต้น (เมื่อผู้ใช้ยังไม่คลิก sort) */
    protected function defaultOrder(Builder $q): void
    {
        $q->orderBy('sort')->orderBy('code');
    }

    /** ตัวกรองเพิ่มเติมบนหัวตาราง: [[id, param, ป้าย "ทั้งหมด", [value => text]]] */
    protected function filters(): array
    {
        return [];
    }

    /** ใช้ค่าตัวกรองเพิ่มเติมกับ query */
    protected function applyFilters(Builder $q): void
    {
    }

    /** ปรับคอลัมน์ที่แสดง (editColumn / addColumn) — คืน rawColumns เพิ่มเติม */
    protected function decorate($dt): array
    {
        return [];
    }

    /** ข้อมูลเพิ่มให้ฟอร์ม */
    protected function formData(?Model $item): array
    {
        return [];
    }

    /** เหตุผลที่ลบไม่ได้ (null = ลบได้) */
    protected function deleteError(Model $item): ?string
    {
        return null;
    }

    /** ตัวแปรเพิ่มให้หน้ารายการ — toolbarView = ปุ่มเพิ่มข้างปุ่ม "เพิ่มข้อมูล" · extraView = modal / script ของหน้านั้น */
    protected function indexData(): array
    {
        return [];
    }

    protected function isSystem(?Model $item): bool
    {
        return $item && ($item->is_system ?? 'N') === 'Y';
    }

    // ─────────────────────────────── actions ───────────────────────────────

    public function index()
    {
        return view('warehouse.setting.index', array_merge([
            'slug'    => $this->slug(),
            'page'    => WarehouseController::PAGES[$this->slug()],
            'columns' => $this->columns(),
            'filters' => $this->filters(),
        ], $this->indexData()));
    }

    public function datatable()
    {
        $q = $this->baseQuery();
        $table = $q->getModel()->getTable();

        if ($search = trim((string) request('search'))) {
            $q->where(function ($w) use ($search, $table) {
                foreach ($this->searchColumns() as $col) {
                    $w->orWhere(str_contains($col, '.') ? $col : "$table.$col", 'like', "%{$search}%");
                }
            });
        }
        if (in_array(request('status'), ['Y', 'N'], true)) {
            $q->where("$table.is_active", request('status'));
        }
        $this->applyFilters($q);
        if (empty(request('order'))) {
            $this->defaultOrder($q);
        }

        $slug = $this->slug();
        $dt = DataTables::of($q)
            ->addColumn('status_switch', function ($item) {
                $checked = $item->is_active === 'Y' ? 'checked' : '';
                $locked = $this->isSystem($item) ? 'disabled title="ประเภทของระบบ ปิดใช้งานไม่ได้"' : '';

                return '<div class="form-check form-switch d-flex justify-content-center mb-0">
                            <input class="form-check-input switch_status" type="checkbox" role="switch"
                                data-id="' . $item->id . '" ' . $checked . ' ' . $locked . '>
                        </div>';
            })
            ->addColumn('btnaction', function ($item) {
                $delete = $this->isSystem($item)
                    ? '<span class="badge bg-label-secondary align-self-center" title="ข้อมูลของระบบ ลบไม่ได้">ระบบ</span>'
                    : '<button type="button" class="btn btn-sm btn-icon btn-danger btn_delete" data-id="' . $item->id . '" title="ลบ">
                            <i class="ti ti-trash ti-sm"></i>
                       </button>';

                return '<div class="d-flex justify-content-center gap-1">
                            <button type="button" class="btn btn-sm btn-icon btn-warning btn_edit" data-id="' . $item->id . '" title="แก้ไข">
                                <i class="ti ti-pencil ti-sm"></i>
                            </button>' . $delete . '
                        </div>';
            });

        $raw = $this->decorate($dt);

        return $dt->rawColumns(array_merge(['status_switch', 'btnaction'], $raw))->make(true);
    }

    public function edit()
    {
        $cls = $this->modelClass();
        $item = request('id') ? $cls::find(request('id')) : null;

        return response()->json([
            'status' => 200,
            'data'   => view($this->formView(), array_merge([
                'item'    => $item,
                'system'  => $this->isSystem($item),
                'hasSort' => $this->hasSort,
            ], $this->formData($item)))->render(),
        ]);
    }

    public function store(Request $request)
    {
        $cls = $this->modelClass();
        $item = $request->id ? $cls::find($request->id) : null;

        if ($request->id && !$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการแก้ไข']);
        }

        // ตัดช่องว่างหน้า-หลังของข้อความทุกช่องก่อนตรวจ
        $request->merge(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $request->except('_token')));

        [$rules, $messages] = $this->rules($request, $item);
        $rules['sort'] = 'nullable|integer|min:0';
        $messages['sort.integer'] = 'ลำดับต้องเป็นตัวเลข';

        $validator = Validator::make($request->all(), $rules, $messages);
        if ($validator->fails()) {
            return response()->json([
                'status'  => 422,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ]);
        }

        $data = $this->payload($request, $item);
        // เพิ่มใหม่แล้วไม่ใส่ลำดับ = ต่อท้าย
        if ($this->hasSort) {
            $data['sort'] = (!$item && ($request->sort === null || $request->sort === ''))
                ? ((int) $cls::max('sort')) + 1
                : (int) $request->sort;
        }
        // แถวของระบบปิดใช้งานไม่ได้
        $data['is_active'] = ($request->has('is_active') || $this->isSystem($item)) ? 'Y' : 'N';

        $userId = AccessControl::currentAccount()?->id;
        $data['updated_by'] = $userId;
        if (!$item) {
            $data['created_by'] = $userId;
            $cls::create($data);
        } else {
            $item->update($data);
        }

        return response()->json([
            'status'  => 200,
            'message' => $item ? 'แก้ไขข้อมูลสำเร็จ' : 'เพิ่มข้อมูลสำเร็จ',
        ]);
    }

    public function destroy(Request $request)
    {
        $cls = $this->modelClass();
        $item = $cls::find($request->id);

        if (!$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการลบ']);
        }
        if ($this->isSystem($item)) {
            return response()->json(['status' => 422, 'message' => 'ข้อมูลนี้เป็นของระบบ ลบไม่ได้']);
        }
        if ($error = $this->deleteError($item)) {
            return response()->json(['status' => 422, 'message' => $error]);
        }

        $item->delete();

        return response()->json(['status' => 200, 'message' => 'ลบข้อมูลสำเร็จ']);
    }

    public function toggleStatus(Request $request)
    {
        $cls = $this->modelClass();
        $item = $cls::find($request->id);

        if (!$item) {
            return response()->json(['status' => 404, 'message' => 'ไม่พบข้อมูลที่ต้องการ']);
        }

        $active = $request->is_active === 'Y' ? 'Y' : 'N';
        if ($active === 'N' && $this->isSystem($item)) {
            return response()->json(['status' => 422, 'message' => 'ข้อมูลนี้เป็นของระบบ ปิดใช้งานไม่ได้']);
        }

        $item->is_active = $active;
        $item->updated_by = AccessControl::currentAccount()?->id;
        $item->save();

        return response()->json([
            'status'    => 200,
            'message'   => $active === 'Y' ? 'เปิดใช้งานแล้ว' : 'ปิดใช้งานแล้ว',
            'is_active' => $active,
        ]);
    }
}
