<?php

use App\Http\Controllers\Production as Production;
use App\Http\Controllers\DepartmentController as DepartmentController;
use App\Http\Controllers\EmpController as EmpController;
use App\Http\Controllers\RoleController as RoleController;
use App\Http\Controllers\MachineController as MachineController;
use App\Http\Controllers\ProdMethodController as ProdMethodController;
use App\Http\Controllers\TempController as TempController;
use App\Http\Controllers\PlanningRemarkController as PlanningRemarkController;
use App\Http\Controllers\QcStatusController as QcStatusController;
use App\Http\Controllers\WorkShiftController as WorkShiftController;

Route::prefix('production-planning')->group(function () {

    Route::get('/order', [Production\OrderController::class, 'index'])->name('production.order.index');
    Route::get('/order/datatable', [Production\OrderController::class, 'datatable'])->name('production.order.datatable');
    Route::get('/order/detail', [Production\OrderController::class, 'detail'])->name('production.order.detail');
    Route::get('/order/convertplanning', [Production\OrderController::class, 'convertPlanning'])->name('production.order.convertplanning');


    // แผนการผลิต Order (อ่านอย่างเดียว) — header ที่ parent_planning_id ว่าง
    Route::get('/order-plan', [Production\OrderPlanController::class, 'index'])->name('production.orderplan.index');
    Route::get('/order-plan/datatable', [Production\OrderPlanController::class, 'datatable'])->name('production.orderplan.datatable');
    Route::get('/order-plan/detail', [Production\OrderPlanController::class, 'detail'])->name('production.orderplan.detail');
    // ออกรายงาน PDF ผังเดียวกับหน้าวางแผน เฉพาะรายการของ Order (16/12/2569)
    Route::get('/order-plan/pdf', [Production\OrderPlanController::class, 'pdf'])->name('production.orderplan.pdf');
    Route::get('/order-plan/excel', [Production\OrderPlanController::class, 'excel'])->name('production.orderplan.excel');


    Route::get('/planning', [Production\ProductionPlanController::class, 'index'])->name('production.planning.index');
    Route::get('/planning/datatable', [Production\ProductionPlanController::class, 'datatable'])->name('production.planning.datatable');
    Route::get('/planning/edit', [Production\ProductionPlanController::class, 'edit'])->name('production.planning.edit');
    Route::get('/planning/edit-item', [Production\ProductionPlanController::class, 'editItem'])->name('production.planning.edit-item');
    Route::get('/planning/order-defaults', [Production\ProductionPlanController::class, 'orderDefaults'])->name('production.planning.order-defaults');
    Route::get('/planning/dept-options',[Production\ProductionPlanController::class, 'deptOptions'])->name('production.planning.dept-options');
    Route::post('/planning/save-item', [Production\ProductionPlanController::class, 'saveItem'])->name('production.planning.save-item');
    Route::post('/planning/update-item-status', [Production\ProductionPlanController::class, 'updateItemStatus'])->name('production.planning.update-item-status');
    Route::post('/planning/save-end-order',[Production\ProductionPlanController::class, 'saveEndOrder'])->name('production.planning.save-end-order');
    Route::post('/planning/save-end-close', [Production\ProductionPlanController::class, 'saveEndClose'])->name('production.planning.save-end-close');
    // Export หน้าวางแผนการผลิต — ใช้เงื่อนไขค้นหา/ตัวกรองชุดเดียวกับตาราง (datatable) — 2026-08-31
    Route::get('/planning/excel', [Production\ProductionPlanController::class, 'excel'])->name('production.planning.excel');
    Route::get('/planning/pdf', [Production\ProductionPlanController::class, 'pdf'])->name('production.planning.pdf');

    // รายงานการผลิต — เพิ่ม 2026-07-31
    Route::get('/report/machine', [Production\ReportController::class, 'machine'])->name('production.report.machine.index');
    // ตัวเลือกเครื่องจักรตามแผนก (cascade dropdown ของหน้ารายงานตามเครื่องจักร)
    Route::get('/report/machine/options', [Production\ReportController::class, 'machineOptions'])->name('production.report.machine.options');
    // ตารางรายงานผลิตตามเครื่องจักร (คืน HTML จัดกลุ่มตามเครื่องจักร ผ่าน AJAX)
    Route::get('/report/machine/table', [Production\ReportController::class, 'machineTable'])->name('production.report.machine.table');
    // บันทึกลำดับคิว (drag & drop) ของเครื่องจักร+วันเดียว — 2026-08-08
    Route::post('/report/machine/queue', [Production\ReportController::class, 'machineQueueReorder'])->name('production.report.machine.queue');
    // Export รายงานผลิตตามเครื่องจักร (ใช้เงื่อนไขค้นหาเดียวกันกับตาราง)
    Route::get('/report/machine/excel', [Production\ReportController::class, 'machineExcel'])->name('production.report.machine.excel');
    Route::get('/report/machine/pdf', [Production\ReportController::class, 'machinePdf'])->name('production.report.machine.pdf');
    Route::get('/report/employee', [Production\ReportController::class, 'employee'])->name('production.report.employee.index');
    // ตัวเลือกพนักงานตามแผนก (cascade dropdown ของหน้ารายงานตามพนักงาน) — 2026-08-11
    Route::get('/report/employee/options', [Production\ReportController::class, 'employeeOptions'])->name('production.report.employee.options');
    // ตาราง time-grid รายวัน (คืน HTML จัดกลุ่มตามพนักงาน) ผ่าน AJAX — 2026-08-11
    Route::get('/report/employee/table', [Production\ReportController::class, 'employeeTable'])->name('production.report.employee.table');
    // Export รายงานผลิตตามพนักงาน (ใช้เงื่อนไขค้นหาเดียวกันกับตาราง) — 2026-08-11
    Route::get('/report/employee/excel', [Production\ReportController::class, 'employeeExcel'])->name('production.report.employee.excel');
    Route::get('/report/employee/pdf', [Production\ReportController::class, 'employeePdf'])->name('production.report.employee.pdf');

    // รายงานการขาดวัตถุดิบ — tb_planning ที่ยังไม่ปิดงาน (end_job != 'Y') กรองด้วยแผนก — 2026-08-13
    Route::get('/report/material-shortage', [Production\ReportController::class, 'materialShortage'])->name('production.report.material-shortage.index');
    // ตารางรายงาน (คืน HTML ผ่าน AJAX)
    Route::get('/report/material-shortage/table', [Production\ReportController::class, 'materialShortageTable'])->name('production.report.material-shortage.table');
    // Export (ใช้เงื่อนไขค้นหาชุดเดียวกับตาราง)
    Route::get('/report/material-shortage/excel', [Production\ReportController::class, 'materialShortageExcel'])->name('production.report.material-shortage.excel');
    Route::get('/report/material-shortage/pdf', [Production\ReportController::class, 'materialShortagePdf'])->name('production.report.material-shortage.pdf');

    // รายงานการผลิตและสูญเสีย (สถิติสูญเสีย) — กรองแผนก + ช่วงวันที่ inplan — 10/11/2569
    Route::get('/report/production-loss', [Production\ReportController::class, 'productionLoss'])->name('production.report.production-loss.index');
    Route::get('/report/production-loss/table', [Production\ReportController::class, 'productionLossTable'])->name('production.report.production-loss.table');
    Route::get('/report/production-loss/excel', [Production\ReportController::class, 'productionLossExcel'])->name('production.report.production-loss.excel');
    Route::get('/report/production-loss/pdf', [Production\ReportController::class, 'productionLossPdf'])->name('production.report.production-loss.pdf');

    // สถานะ Planning (master data)
    Route::get('/planning-status', [Production\PlanningStatusController::class, 'index'])->name('production.planningstatus.index');
    Route::get('/planning-status/datatable', [Production\PlanningStatusController::class, 'datatable'])->name('production.planningstatus.datatable');
    Route::get('/planning-status/edit', [Production\PlanningStatusController::class, 'edit'])->name('production.planningstatus.edit');
    Route::post('/planning-status/save', [Production\PlanningStatusController::class, 'save'])->name('production.planningstatus.save');

    // Semi & Pigment — เพิ่ม/แก้ไข/ลบ จาก modal ของหน้า Planning Item (บันทึกลงฐานข้อมูลทันที)
    Route::post('/semi-pigment/entry/store',  [Production\SemiPigmentController::class, 'entryStore'])->name('production.semipigment.entry.store');
    // สร้าง Semi กรอกเอง (ไม่ผูกแผนการผลิต) จากหน้า Planning → เข้ารายการรออนุมัติ
    Route::post('/semi-pigment/standalone/store', [Production\SemiPigmentController::class, 'standaloneStore'])->name('production.semipigment.standalone.store');
    Route::post('/semi-pigment/entry/update', [Production\SemiPigmentController::class, 'entryUpdate'])->name('production.semipigment.entry.update');
    Route::post('/semi-pigment/entry/delete', [Production\SemiPigmentController::class, 'entryDestroy'])->name('production.semipigment.entry.delete');

    // Pigment — เพิ่ม/แก้ไข/ลบ จาก modal ของหน้า Planning Item (แยกจาก Semi, บันทึกลง tb_pigment)
    Route::post('/pigment/entry/store',  [Production\PigmentController::class, 'entryStore'])->name('production.pigment.entry.store');
    Route::post('/pigment/entry/update', [Production\PigmentController::class, 'entryUpdate'])->name('production.pigment.entry.update');
    Route::post('/pigment/entry/delete', [Production\PigmentController::class, 'entryDestroy'])->name('production.pigment.entry.delete');

    // Pigment (หน้าอนุมัติ) — แยกจากหน้า Semi & Pigment เดิม
    Route::get('/pigment', [Production\PigmentController::class, 'index'])->name('production.pigment.index');
    Route::get('/pigment/datatable', [Production\PigmentController::class, 'datatable'])->name('production.pigment.datatable');
    // Export Excel "ใบขอสั่ง PIGMENT" — ใช้เงื่อนไขค้นหาชุดเดียวกับ datatable (ทุกหน้า ไม่แบ่งหน้า)
    Route::get('/pigment/export-excel', [Production\PigmentController::class, 'exportExcel'])->name('production.pigment.export-excel');
    // Export PDF "ใบขอสั่ง PIGMENT" — ผังคอลัมน์ตรงกับไฟล์ Excel (เงื่อนไขค้นหาชุดเดียวกัน ทุกหน้า)
    Route::get('/pigment/export-pdf', [Production\PigmentController::class, 'exportPdf'])->name('production.pigment.export-pdf');
    Route::get('/pigment/edit', [Production\PigmentController::class, 'editForm'])->name('production.pigment.edit');
    Route::post('/pigment/approve', [Production\PigmentController::class, 'approve'])->name('production.pigment.approve');
    Route::post('/pigment/reject', [Production\PigmentController::class, 'reject'])->name('production.pigment.reject');

    // Semi & Pigment (รออนุมัติ)
    Route::get('/semi-pigment', [Production\SemiPigmentController::class, 'index'])->name('production.semipigment.index');
    Route::get('/semi-pigment/datatable', [Production\SemiPigmentController::class, 'datatable'])->name('production.semipigment.datatable');
    // Export Excel "ใบขอสั่งทำ SEMI" — ใช้เงื่อนไขค้นหาชุดเดียวกับ datatable (ทุกหน้า ไม่แบ่งหน้า)
    Route::get('/semi-pigment/export-excel', [Production\SemiPigmentController::class, 'exportExcel'])->name('production.semipigment.export-excel');
    // Export PDF "ใบขอสั่งทำ SEMI" — ผังคอลัมน์ตรงกับไฟล์ Excel (เงื่อนไขค้นหาชุดเดียวกัน ทุกหน้า)
    Route::get('/semi-pigment/export-pdf', [Production\SemiPigmentController::class, 'exportPdf'])->name('production.semipigment.export-pdf');
    Route::get('/semi-pigment/edit', [Production\SemiPigmentController::class, 'editForm'])->name('production.semipigment.edit');
    Route::post('/semi-pigment/approve', [Production\SemiPigmentController::class, 'approve'])->name('production.semipigment.approve');
    Route::post('/semi-pigment/reject', [Production\SemiPigmentController::class, 'reject'])->name('production.semipigment.reject');

    // Semi & Pigment (อนุมัติแล้ว) — รวมเข้ากับหน้า semi-pigment แล้ว
    Route::post('/semi-pigment/convertplanning', [Production\SemiPigmentController::class, 'convertplanning'])->name('production.semipigment.convertplanning');
    // ต้นไม้สถานะแผนการผลิตที่สร้างจาก Semi (recursive) — ใช้ใน modal ของหน้า Planning Item
    Route::get('/semi-pigment/plan-tree', [Production\SemiPigmentController::class, 'planTree'])->name('production.semipigment.plan-tree');


    // department
    Route::get('/department', [DepartmentController::class, 'index'])->name('department.index');
    Route::get('/department/datatable', [DepartmentController::class, 'datatable'])->name('department.datatable');
    Route::get('/department/edit', [DepartmentController::class, 'edit'])->name('department.edit');
    Route::post('/department/store', [DepartmentController::class, 'store'])->name('department.store');
    Route::post('/department/toggle-status', [DepartmentController::class, 'toggleStatus'])->name('department.toggle-status');

    // พนักงาน (employee) — ข้อมูลจากตาราง emp
    Route::get('/employee', [EmpController::class, 'index'])->name('employee.index');
    Route::get('/employee/datatable', [EmpController::class, 'datatable'])->name('employee.datatable');
    Route::get('/employee/edit', [EmpController::class, 'edit'])->name('employee.edit');
    Route::post('/employee/store', [EmpController::class, 'store'])->name('employee.store');
    Route::post('/employee/delete', [EmpController::class, 'destroy'])->name('employee.delete');   // ลบ = is_active N (18/12/2569)
    Route::post('/employee/restore', [EmpController::class, 'restore'])->name('employee.restore'); // กู้คืน = is_active Y (18/12/2569)

    // จัดการสิทธิ์การใช้งาน (Role)
    Route::get('/role', [RoleController::class, 'index'])->name('role.index');
    Route::get('/role/datatable', [RoleController::class, 'datatable'])->name('role.datatable');
    Route::get('/role/edit', [RoleController::class, 'edit'])->name('role.edit');
    Route::post('/role/store', [RoleController::class, 'store'])->name('role.store');
    Route::post('/role/delete', [RoleController::class, 'destroy'])->name('role.delete');

    // เครื่องจักร (Machine)
    Route::get('/machine', [MachineController::class, 'index'])->name('machine.index');
    Route::get('/machine/datatable', [MachineController::class, 'datatable'])->name('machine.datatable');
    Route::get('/machine/edit', [MachineController::class, 'edit'])->name('machine.edit');
    Route::post('/machine/store', [MachineController::class, 'store'])->name('machine.store');
    Route::post('/machine/delete', [MachineController::class, 'destroy'])->name('machine.delete');
    Route::post('/machine/reorder', [MachineController::class, 'reorder'])->name('machine.reorder'); // ลากจัดลำดับ (14/12/2569)

    // วิธีการผลิต (Production Method — master)
    Route::get('/prod-method', [ProdMethodController::class, 'index'])->name('prodmethod.index');
    Route::get('/prod-method/datatable', [ProdMethodController::class, 'datatable'])->name('prodmethod.datatable');
    Route::get('/prod-method/edit', [ProdMethodController::class, 'edit'])->name('prodmethod.edit');
    Route::post('/prod-method/store', [ProdMethodController::class, 'store'])->name('prodmethod.store');
    Route::post('/prod-method/toggle-status', [ProdMethodController::class, 'toggleStatus'])->name('prodmethod.toggle-status');

    // ใบขอเปลี่ยนแปลงคำสั่งซื้อจากภายใน (ดึง Order ที่ปิดจบงาน end_close = Y แล้วออก PDF)
    Route::get('/order-change-request', [Production\OrderChangeRequestController::class, 'index'])->name('production.orderchange.index');
    Route::get('/order-change-request/pdf', [Production\OrderChangeRequestController::class, 'pdf'])->name('production.orderchange.pdf');

    // Temp (master)
    Route::get('/temp', [TempController::class, 'index'])->name('temp.index');
    Route::get('/temp/datatable', [TempController::class, 'datatable'])->name('temp.datatable');
    Route::get('/temp/edit', [TempController::class, 'edit'])->name('temp.edit');
    Route::post('/temp/store', [TempController::class, 'store'])->name('temp.store');
    Route::post('/temp/delete', [TempController::class, 'destroy'])->name('temp.delete');
    Route::post('/temp/toggle-status', [TempController::class, 'toggleStatus'])->name('temp.toggle-status');

    // หมายเหตุวางแผน (master) — ตาราง tb_planning_remark
    Route::get('/planning-remark', [PlanningRemarkController::class, 'index'])->name('planningremark.index');
    Route::get('/planning-remark/datatable', [PlanningRemarkController::class, 'datatable'])->name('planningremark.datatable');
    Route::get('/planning-remark/edit', [PlanningRemarkController::class, 'edit'])->name('planningremark.edit');
    Route::post('/planning-remark/store', [PlanningRemarkController::class, 'store'])->name('planningremark.store');
    Route::post('/planning-remark/delete', [PlanningRemarkController::class, 'destroy'])->name('planningremark.delete');
    Route::post('/planning-remark/toggle-status', [PlanningRemarkController::class, 'toggleStatus'])->name('planningremark.toggle-status');

    // สถานะ QC (master) — ตาราง tb_qc_status (09/09/2569)
    Route::get('/qc-status', [QcStatusController::class, 'index'])->name('qcstatus.index');
    Route::get('/qc-status/datatable', [QcStatusController::class, 'datatable'])->name('qcstatus.datatable');
    Route::get('/qc-status/edit', [QcStatusController::class, 'edit'])->name('qcstatus.edit');
    Route::post('/qc-status/store', [QcStatusController::class, 'store'])->name('qcstatus.store');
    Route::post('/qc-status/delete', [QcStatusController::class, 'destroy'])->name('qcstatus.delete');
    Route::post('/qc-status/toggle-status', [QcStatusController::class, 'toggleStatus'])->name('qcstatus.toggle-status');

    // กะการผลิต (master) — ตาราง tb_work_shift (10/11/2569)
    Route::get('/work-shift', [WorkShiftController::class, 'index'])->name('workshift.index');
    Route::get('/work-shift/datatable', [WorkShiftController::class, 'datatable'])->name('workshift.datatable');
    Route::get('/work-shift/edit', [WorkShiftController::class, 'edit'])->name('workshift.edit');
    Route::post('/work-shift/store', [WorkShiftController::class, 'store'])->name('workshift.store');
    Route::post('/work-shift/delete', [WorkShiftController::class, 'destroy'])->name('workshift.delete');
    Route::post('/work-shift/toggle-status', [WorkShiftController::class, 'toggleStatus'])->name('workshift.toggle-status');

});
