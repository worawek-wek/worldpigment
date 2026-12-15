<?php

use App\Http\Controllers\TestMaiController;

// TestMai (access_testmai — ใบเทส) — เมนู Settings 15/12/2569
// ⚠ ไฟล์นี้ถูก include ใน group middleware('auth') ของ web.php แล้ว — ห้ามครอบ auth ซ้ำ
Route::prefix('testmai')->group(function () {

    Route::get('/',          [TestMaiController::class, 'index'])->name('testmai.index');
    Route::get('/datatable', [TestMaiController::class, 'datatable'])->name('testmai.datatable');
    Route::get('/edit',      [TestMaiController::class, 'edit'])->name('testmai.edit');
    Route::post('/store',    [TestMaiController::class, 'store'])->name('testmai.store');
    Route::post('/delete',   [TestMaiController::class, 'destroy'])->name('testmai.delete');
    // ประวัติการแก้ไข (tb_testmai_history) 15/12/2569
    Route::get('/history',   [TestMaiController::class, 'history'])->name('testmai.history');
    // นำเข้าไฟล์ .sql จากโปรแกรมเดิม: สรุปก่อน → ยืนยัน 15/12/2569
    Route::post('/import/preview', [TestMaiController::class, 'importPreview'])->name('testmai.import.preview');
    Route::post('/import/confirm', [TestMaiController::class, 'importConfirm'])->name('testmai.import.confirm');

});
