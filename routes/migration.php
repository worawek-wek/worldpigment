<?php

use App\Http\Controllers\SystemMigrationController;

// ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก — ย้ายงานค้างจาก mmtt → tb_planning (07/12/2569)
// ⚠ ไฟล์นี้ถูก include ใน group middleware('auth') ของ web.php แล้ว — ห้ามครอบ auth ซ้ำ
Route::prefix('system-migration')->group(function () {

    Route::get('/',              [SystemMigrationController::class, 'index'])->name('systemmigration.index');
    Route::get('/stats',         [SystemMigrationController::class, 'stats'])->name('systemmigration.stats');
    Route::post('/migrate',      [SystemMigrationController::class, 'migrate'])->name('systemmigration.migrate');        // execute=0 ตรวจ / 1 ย้ายจริง
    Route::post('/prod-method',  [SystemMigrationController::class, 'prodMethod'])->name('systemmigration.prod-method'); // วิธีล้าง Remark3
    Route::post('/rollback',     [SystemMigrationController::class, 'rollback'])->name('systemmigration.rollback');
    Route::get('/csv/{file}',    [SystemMigrationController::class, 'csv'])->name('systemmigration.csv');

});
