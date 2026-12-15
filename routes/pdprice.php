<?php

use App\Http\Controllers\PdPriceController;

// ราคาทุน (pdprice) — เมนู Settings 15/12/2569
// ⚠ ไฟล์นี้ถูก include ใน group middleware('auth') ของ web.php แล้ว — ห้ามครอบ auth ซ้ำ
Route::prefix('pdprice')->group(function () {

    Route::get('/',          [PdPriceController::class, 'index'])->name('pdprice.index');
    Route::get('/datatable', [PdPriceController::class, 'datatable'])->name('pdprice.datatable');
    Route::get('/edit',      [PdPriceController::class, 'edit'])->name('pdprice.edit');
    Route::post('/store',    [PdPriceController::class, 'store'])->name('pdprice.store');
    Route::post('/delete',   [PdPriceController::class, 'destroy'])->name('pdprice.delete');
    // ประวัติการแก้ไข (tb_pdprice_history) 15/12/2569
    Route::get('/history',   [PdPriceController::class, 'history'])->name('pdprice.history');
    // นำเข้าไฟล์ราคาทุน: สรุปก่อน → ยืนยัน 15/12/2569
    Route::post('/import/preview', [PdPriceController::class, 'importPreview'])->name('pdprice.import.preview');
    Route::post('/import/confirm', [PdPriceController::class, 'importConfirm'])->name('pdprice.import.confirm');

});
