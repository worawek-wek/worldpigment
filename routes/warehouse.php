<?php

use App\Http\Controllers\Warehouse\WhAdjustController;
use App\Http\Controllers\Warehouse\WhCountController;
use App\Http\Controllers\Warehouse\WhDispatchController;
use App\Http\Controllers\Warehouse\WhIssueController;
use App\Http\Controllers\Warehouse\WhItemController;
use App\Http\Controllers\Warehouse\WhLocationController;
use App\Http\Controllers\Warehouse\WhLookupController;
use App\Http\Controllers\Warehouse\WhMovementTypeController;
use App\Http\Controllers\Warehouse\WhPeriodController;
use App\Http\Controllers\Warehouse\WhReceiveFgController;
use App\Http\Controllers\Warehouse\WhReceiveOtherController;
use App\Http\Controllers\Warehouse\WhReportController;
use App\Http\Controllers\Warehouse\WhReserveController;
use App\Http\Controllers\Warehouse\WhReturnController;
use App\Http\Controllers\Warehouse\WhStockReportController;
use App\Http\Controllers\Warehouse\WhTransferController;
use App\Http\Controllers\Warehouse\WhUnitController;
use App\Http\Controllers\Warehouse\WhWarehouseController;
use App\Http\Controllers\WarehouseController;

// ระบบคลังสินค้า (เมนู WH-คลังสินค้า) — 21/12/2569
// ถูก @include_once ภายใน group middleware('auth') ใน web.php แล้ว — ห้ามครอบ auth ซ้ำ
// route name = warehouse.<slug>.<action> ⇒ namespace สิทธิ์ = warehouse.<slug> แยกทุกเมนู
Route::prefix('warehouse')->group(function () {
    // ── หน้าที่พัฒนาแล้ว: slug => controller ──
    // ตั้งค่าคลังสินค้า (master) — 21/12/2569 · โครงกลาง WarehouseMasterController
    $built = [
        'setting-item'      => WhItemController::class,      // ทะเบียนสินค้า / วัตถุดิบ — 22/12/2569
        'setting-warehouse' => WhWarehouseController::class,
        'setting-location'  => WhLocationController::class,
        'setting-unit'      => WhUnitController::class,
        'setting-movement'  => WhMovementTypeController::class,
    ];

    foreach ($built as $slug => $controller) {
        Route::get('/' . $slug,                    [$controller, 'index'])->name("warehouse.$slug.index");
        Route::get('/' . $slug . '/datatable',     [$controller, 'datatable'])->name("warehouse.$slug.datatable");
        Route::get('/' . $slug . '/edit',          [$controller, 'edit'])->name("warehouse.$slug.edit");
        Route::post('/' . $slug . '/store',        [$controller, 'store'])->name("warehouse.$slug.store");
        Route::post('/' . $slug . '/delete',       [$controller, 'destroy'])->name("warehouse.$slug.delete");
        Route::post('/' . $slug . '/toggle-status', [$controller, 'toggleStatus'])->name("warehouse.$slug.toggle-status");
    }

    // ทะเบียนสินค้า: เติมฟอร์มจากรหัส + ดึงรหัสจากตารางเดิม — 22/12/2569
    Route::get('/setting-item/lookup',      [WhItemController::class, 'lookup'])->name('warehouse.setting-item.lookup');
    Route::get('/setting-item/import-list', [WhItemController::class, 'importList'])->name('warehouse.setting-item.import-list');
    Route::post('/setting-item/import',     [WhItemController::class, 'import'])->name('warehouse.setting-item.import');

    // รับเข้าอื่น ๆ — 22/12/2569
    $built['receive-other'] = WhReceiveOtherController::class;
    Route::get('/receive-other',            [WhReceiveOtherController::class, 'index'])->name('warehouse.receive-other.index');
    Route::get('/receive-other/datatable',  [WhReceiveOtherController::class, 'datatable'])->name('warehouse.receive-other.datatable');
    Route::get('/receive-other/item-info',  [WhReceiveOtherController::class, 'itemInfo'])->name('warehouse.receive-other.item-info');
    Route::get('/receive-other/show',       [WhReceiveOtherController::class, 'show'])->name('warehouse.receive-other.show');
    Route::post('/receive-other/store',     [WhReceiveOtherController::class, 'store'])->name('warehouse.receive-other.store');
    Route::post('/receive-other/void',      [WhReceiveOtherController::class, 'void'])->name('warehouse.receive-other.void');

    // รับสินค้าสำเร็จรูปจากการผลิต — 22/12/2569
    $built['receive-fg'] = WhReceiveFgController::class;
    Route::get('/receive-fg',               [WhReceiveFgController::class, 'index'])->name('warehouse.receive-fg.index');
    Route::get('/receive-fg/pending',       [WhReceiveFgController::class, 'pending'])->name('warehouse.receive-fg.pending');
    Route::get('/receive-fg/prepare',       [WhReceiveFgController::class, 'prepare'])->name('warehouse.receive-fg.prepare');
    Route::get('/receive-fg/datatable',     [WhReceiveFgController::class, 'datatable'])->name('warehouse.receive-fg.datatable');
    Route::get('/receive-fg/show',          [WhReceiveFgController::class, 'show'])->name('warehouse.receive-fg.show');
    Route::post('/receive-fg/store',        [WhReceiveFgController::class, 'store'])->name('warehouse.receive-fg.store');
    Route::post('/receive-fg/skip',         [WhReceiveFgController::class, 'skip'])->name('warehouse.receive-fg.skip');
    Route::post('/receive-fg/void',         [WhReceiveFgController::class, 'void'])->name('warehouse.receive-fg.void');

    // เบิกเข้าผลิต / คืนเข้าคลัง — 22/12/2569
    $built['issue'] = WhIssueController::class;
    $built['return'] = WhReturnController::class;
    foreach (['issue' => WhIssueController::class, 'return' => WhReturnController::class] as $slug => $controller) {
        Route::get('/' . $slug,                [$controller, 'index'])->name("warehouse.$slug.index");
        Route::get('/' . $slug . '/datatable', [$controller, 'datatable'])->name("warehouse.$slug.datatable");
        Route::get('/' . $slug . '/jobs',      [$controller, 'jobs'])->name("warehouse.$slug.jobs");
        Route::get('/' . $slug . '/job',       [$controller, 'job'])->name("warehouse.$slug.job");
        Route::get('/' . $slug . '/show',      [$controller, 'show'])->name("warehouse.$slug.show");
        Route::post('/' . $slug . '/store',    [$controller, 'store'])->name("warehouse.$slug.store");
        Route::post('/' . $slug . '/void',     [$controller, 'void'])->name("warehouse.$slug.void");
    }
    Route::get('/issue/item-stock',         [WhIssueController::class, 'itemStock'])->name('warehouse.issue.item-stock');
    Route::get('/issue/pdf',                [WhIssueController::class, 'pdf'])->name('warehouse.issue.pdf');

    // ย้ายคลัง / จองสินค้า / จ่ายสินค้าออก — 22/12/2569
    $built['transfer'] = WhTransferController::class;
    $built['reserve'] = WhReserveController::class;
    $built['dispatch'] = WhDispatchController::class;
    foreach (['transfer' => WhTransferController::class, 'dispatch' => WhDispatchController::class] as $slug => $controller) {
        Route::get('/' . $slug,                [$controller, 'index'])->name("warehouse.$slug.index");
        Route::get('/' . $slug . '/datatable', [$controller, 'datatable'])->name("warehouse.$slug.datatable");
        Route::get('/' . $slug . '/show',      [$controller, 'show'])->name("warehouse.$slug.show");
        Route::post('/' . $slug . '/store',    [$controller, 'store'])->name("warehouse.$slug.store");
        Route::post('/' . $slug . '/void',     [$controller, 'void'])->name("warehouse.$slug.void");
    }
    Route::get('/transfer/stock',           [WhTransferController::class, 'stock'])->name('warehouse.transfer.stock');
    Route::get('/dispatch/orders',          [WhDispatchController::class, 'orders'])->name('warehouse.dispatch.orders');
    Route::get('/dispatch/order',           [WhDispatchController::class, 'order'])->name('warehouse.dispatch.order');
    Route::get('/dispatch/pdf',             [WhDispatchController::class, 'pdf'])->name('warehouse.dispatch.pdf');
    Route::get('/reserve',                  [WhReserveController::class, 'index'])->name('warehouse.reserve.index');
    Route::get('/reserve/datatable',        [WhReserveController::class, 'datatable'])->name('warehouse.reserve.datatable');
    Route::get('/reserve/orders',           [WhReserveController::class, 'orders'])->name('warehouse.reserve.orders');
    Route::get('/reserve/order',            [WhReserveController::class, 'order'])->name('warehouse.reserve.order');
    Route::post('/reserve/store',           [WhReserveController::class, 'store'])->name('warehouse.reserve.store');
    Route::post('/reserve/release',         [WhReserveController::class, 'release'])->name('warehouse.reserve.release');

    // ตรวจนับ / ปรับปรุงยอด / อนุมัติ / ปิดงวด — 22/12/2569 · อนุมัติเป็น namespace แยก = สิทธิ์แยก
    $built['count'] = WhCountController::class;
    $built['adjust'] = $built['adjust-approve'] = WhAdjustController::class;
    $built['period-close'] = WhPeriodController::class;
    Route::get('/count',                    [WhCountController::class, 'index'])->name('warehouse.count.index');
    Route::get('/count/datatable',          [WhCountController::class, 'datatable'])->name('warehouse.count.datatable');
    Route::get('/count/sheet',              [WhCountController::class, 'sheet'])->name('warehouse.count.sheet');
    Route::get('/count/pdf',                [WhCountController::class, 'pdf'])->name('warehouse.count.pdf');
    Route::post('/count/store',             [WhCountController::class, 'store'])->name('warehouse.count.store');
    Route::post('/count/save',              [WhCountController::class, 'save'])->name('warehouse.count.save');
    Route::post('/count/extra',             [WhCountController::class, 'extra'])->name('warehouse.count.extra');
    Route::post('/count/extra-delete',      [WhCountController::class, 'extraDelete'])->name('warehouse.count.extra-delete');
    Route::post('/count/finish',            [WhCountController::class, 'finish'])->name('warehouse.count.finish');
    Route::post('/count/cancel',            [WhCountController::class, 'cancel'])->name('warehouse.count.cancel');
    foreach (['adjust', 'adjust-approve'] as $slug) {
        Route::get('/' . $slug,                [WhAdjustController::class, 'index'])->defaults('mode', $slug)->name("warehouse.$slug.index");
        Route::get('/' . $slug . '/datatable', [WhAdjustController::class, 'datatable'])->name("warehouse.$slug.datatable");
        Route::get('/' . $slug . '/show',      [WhAdjustController::class, 'show'])->defaults('mode', $slug)->name("warehouse.$slug.show");
    }
    Route::get('/adjust/stock',             [WhAdjustController::class, 'stock'])->name('warehouse.adjust.stock');
    Route::get('/adjust/item-cost',         [WhAdjustController::class, 'itemCost'])->name('warehouse.adjust.item-cost');
    Route::post('/adjust/store',            [WhAdjustController::class, 'store'])->name('warehouse.adjust.store');
    Route::post('/adjust-approve/decide',   [WhAdjustController::class, 'decide'])->name('warehouse.adjust-approve.decide');
    Route::get('/period-close',             [WhPeriodController::class, 'index'])->name('warehouse.period-close.index');
    Route::get('/period-close/detail',      [WhPeriodController::class, 'detail'])->name('warehouse.period-close.detail');
    Route::get('/period-close/excel',       [WhPeriodController::class, 'excel'])->name('warehouse.period-close.excel');
    Route::post('/period-close/close',      [WhPeriodController::class, 'close'])->name('warehouse.period-close.close');
    Route::post('/period-close/reopen',     [WhPeriodController::class, 'reopen'])->name('warehouse.period-close.reopen');

    // สอบถามสต๊อก: ยอดคงเหลือ / Stock Card — 22/12/2569
    $built['stock-balance'] = $built['stock-card'] = WhStockReportController::class;
    Route::get('/stock-balance',            [WhStockReportController::class, 'balance'])->name('warehouse.stock-balance.index');
    Route::get('/stock-balance/datatable',  [WhStockReportController::class, 'balanceData'])->name('warehouse.stock-balance.datatable');
    Route::get('/stock-balance/excel',      [WhStockReportController::class, 'balanceExcel'])->name('warehouse.stock-balance.excel');
    Route::get('/stock-card',               [WhStockReportController::class, 'card'])->name('warehouse.stock-card.index');
    Route::get('/stock-card/table',         [WhStockReportController::class, 'cardTable'])->name('warehouse.stock-card.table');
    Route::get('/stock-card/excel',         [WhStockReportController::class, 'cardExcel'])->name('warehouse.stock-card.excel');

    // ภาพรวม / ติดตาม Lot / รายงาน — 22/12/2569
    $built['dashboard'] = $built['lot-trace'] = $built['report'] = WhReportController::class;
    Route::get('/dashboard',                [WhReportController::class, 'dashboard'])->name('warehouse.dashboard.index');
    Route::get('/lot-trace',                [WhReportController::class, 'trace'])->name('warehouse.lot-trace.index');
    Route::get('/report',                   [WhReportController::class, 'index'])->name('warehouse.report.index');
    Route::get('/report/table',             [WhReportController::class, 'table'])->name('warehouse.report.table');
    Route::get('/report/excel',             [WhReportController::class, 'excel'])->name('warehouse.report.excel');
    Route::get('/report/pdf',               [WhReportController::class, 'pdf'])->name('warehouse.report.pdf');

    // ค้นสินค้าในทะเบียน ใช้ร่วมทุกหน้าคลัง — ชื่อ route ไม่ขึ้นกับเมนูใด (เหลือด่าน auth) — 22/12/2569
    Route::get('/lookup/items', [WhLookupController::class, 'items'])->name('whlookup.items');

    // ── หน้าที่ยังเป็นหน้าเปล่า (WarehouseController::page) ──
    // เริ่มพัฒนาหน้าไหน ให้เพิ่ม route จริงด้านบน (คงชื่อ warehouse.<slug>.index) — loop นี้จะข้ามให้เอง
    foreach (array_keys(WarehouseController::PAGES) as $slug) {
        if (isset($built[$slug])) {
            continue;
        }
        Route::get('/' . $slug, [WarehouseController::class, 'page'])
            ->defaults('page', $slug)
            ->name('warehouse.' . $slug . '.index');
    }
});
