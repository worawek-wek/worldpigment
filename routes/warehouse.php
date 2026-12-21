<?php

use App\Http\Controllers\Warehouse\WhLocationController;
use App\Http\Controllers\Warehouse\WhMovementTypeController;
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
