<?php

return [
    'ColorMatching' => [
        'title' => 'T-เทียบสี',
        'icon' => 'ti-palette',
        'route_name' => 'color_matching.index',
        'permission' => 'color_matching read',
    ],
    'Quotation' => [
        'title' => 'Q-ใบเสนอราคา',
        'icon' => 'ti-file-invoice',
        'route_name' => 'quotation.index',
        'permission' => 'quotation read',
    ],
    'Saleinfo' => [
        'title' => 'I-กำหนดราคา',
        'icon' => 'ti-tag',
        'route_name' => 'saleinfo.index',
        'permission' => 'saleinfo read',
    ],
    'Order' => [
        'title' => 'O-Order',
        'icon' => 'ti-shopping-cart',
        'route_name' => 'order.index',
        'permission' => 'order read',
    ],

    'Production' => [
        'title' => 'PL-แผนการผลิต',
        'icon' => 'ti-calendar-stats',
        'permission' => 'production read',
        'sub_menu' => [
            'ProductionOrder' => [
                'title' => 'Sale Order',
                'icon' => '',
                'menu_parent' => 'Production',
                'route_name' => 'production.order.index',
                'permission' => 'production read',
            ],
            'ProductionOrderPlan' => [
                'title' => 'แผนการผลิต Order',
                'icon' => '',
                'menu_parent' => 'Production',
                'route_name' => 'production.orderplan.index',
                'permission' => 'productionplanning read',
            ],
            'SemiPigment' => [
                'title' => 'อนุมัติ Semi',
                'icon' => '',
                'menu_parent' => 'Production',
                'route_name' => 'production.semipigment.index',
                'permission' => 'productionplanning read',
            ],
            // 'PigmentApproval' => [ ลูกค้ายกเลิก 2026-08-25
            //     'title' => 'อนุมัติ Pigment',
            //     'icon' => '',
            //     'menu_parent' => 'Production',
            //     'route_name' => 'production.pigment.index',
            //     'permission' => 'productionplanning read',
            // ],
            'ProductionPlanning' => [
                'title' => 'วางแผนการผลิต',
                'icon' => '',
                'menu_parent' => 'Production',
                'route_name' => 'production.planning.index',
                'permission' => 'productionplanning read',
            ],
            // กลุ่มย่อย "รายงาน" (ซ้อนอีกชั้นใต้แผนการผลิต) — เพิ่ม 2026-07-31
            'ProductionReport' => [
                'title' => 'รายงาน',
                'icon' => '',
                'menu_parent' => 'Production',
                'permission' => 'productionplanning read',
                'sub_menu' => [
                    'ProductionReportMachine' => [
                        'title' => 'รายงานผลิตตามเครื่องจักร',
                        'icon' => '',
                        'menu_parent' => 'ProductionReport',
                        'route_name' => 'production.report.machine.index',
                        'permission' => 'productionplanning read',
                    ],
                    'ProductionReportEmployee' => [
                        'title' => 'รายงานผลิตตามพนักงาน',
                        'icon' => '',
                        'menu_parent' => 'ProductionReport',
                        'route_name' => 'production.report.employee.index',
                        'permission' => 'productionplanning read',
                    ],
                    'OrderChangeRequest' => [
                        'title' => 'ใบขอเปลี่ยนแปลงคำสั่งซื้อภายใน',
                        'icon' => '',
                        'menu_parent' => 'ProductionReport',
                        'route_name' => 'production.orderchange.index',
                        'permission' => 'productionplanning read',
                    ],
                    // รายงานการขาดวัตถุดิบ — งานใน tb_planning ที่ยังไม่ปิดงาน (end_job != 'Y') — เพิ่ม 13/08/2569
                    'ProductionReportMaterialShortage' => [
                        'title' => 'รายงานการขาดวัตถุดิบ',
                        'icon' => '',
                        'menu_parent' => 'ProductionReport',
                        'route_name' => 'production.report.material-shortage.index',
                        'permission' => 'productionplanning read',
                    ],
                    // รายงานการผลิตและสูญเสีย (สถิติสูญเสีย) — เพิ่ม 10/11/2569
                    'ProductionReportLoss' => [
                        'title' => 'รายงานสถิติสูญเสีย',
                        'icon' => '',
                        'menu_parent' => 'ProductionReport',
                        'route_name' => 'production.report.production-loss.index',
                        'permission' => 'productionplanning read',
                    ],
                ],
            ],
        ],
    ],
    // ข้อมูลสินค้า (tb_products) — ต่อจากแผนการผลิต — เพิ่ม 07/08/2569
    'Product' => [
        'title' => 'P-ข้อมูลสินค้า',
        'icon' => 'ti-box',
        'route_name' => 'product.index',
        'permission' => 'product read',
    ],
    'Customer' => [
        'title' => 'C-ฐานข้อมูลลูกค้า',
        'icon' => 'ti-address-book',
        'route_name' => 'customer.index',
        'permission' => 'customer read',
    ],
    // ระบบ Complaint & NCR — ต่อจากฐานข้อมูลลูกค้า — เพิ่ม 26/11/2569
    // 06/12/2569 แยกเป็นกลุ่มเมนู 2 เมนูย่อย (ผู้ใช้สั่ง) — key ลูก 'Complaint' คงเดิม ⇒ role ที่เคยติ๊กไว้ยังเข้าได้
    'ComplaintGroup' => [
        'title' => 'NC-Complaint & NCR',
        'icon' => 'ti-message-report',
        'permission' => 'complaint read',
        'sub_menu' => [
            'Complaint' => [
                'title' => 'ระบบ Complaint & NCR',
                'icon' => '',
                'menu_parent' => 'ComplaintGroup',
                'route_name' => 'complaint.index',
                'permission' => 'complaint read',
            ],
            // สรุปสาเหตุ — namespace แยก (complaintcause) ⇒ ติ๊กสิทธิ์ได้แยกจากหน้าหลัก
            'ComplaintCause' => [
                'title' => 'สรุปสาเหตุ',
                'icon' => '',
                'menu_parent' => 'ComplaintGroup',
                'route_name' => 'complaintcause.index',
                'permission' => 'complaint read',
            ],
        ],
    ],
    // ระบบคลังสินค้า — ต่อจาก NC-Complaint — 21/12/2569 (ผู้ใช้สั่ง · ทุกเมนูยังเป็นหน้าเปล่า WarehouseController::page)
    // route = warehouse.<slug>.index ⇒ สิทธิ์แยกทุกเมนู · slug ต้องตรงกับ WarehouseController::PAGES
    'WarehouseGroup' => [
        'title' => 'WH-คลังสินค้า',
        'icon' => 'ti-building-warehouse',
        'permission' => 'warehouse read',
        'sub_menu' => [
            'WhDashboard' => [
                'title' => 'ภาพรวมคลังสินค้า',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'route_name' => 'warehouse.dashboard.index',
                'permission' => 'warehouse read',
            ],
            'WhReceiveGroup' => [
                'title' => 'รับเข้าคลัง',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'permission' => 'warehouse read',
                'sub_menu' => [
                    'WhReceivePo' => [
                        'title' => 'รับเข้าจากใบสั่งซื้อ (PO)',
                        'icon' => '',
                        'menu_parent' => 'WhReceiveGroup',
                        'route_name' => 'warehouse.receive-po.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhReceiveFg' => [
                        'title' => 'รับสินค้าสำเร็จรูปจากการผลิต',
                        'icon' => '',
                        'menu_parent' => 'WhReceiveGroup',
                        'route_name' => 'warehouse.receive-fg.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhReceiveOther' => [
                        'title' => 'รับเข้าอื่น ๆ',
                        'icon' => '',
                        'menu_parent' => 'WhReceiveGroup',
                        'route_name' => 'warehouse.receive-other.index',
                        'permission' => 'warehouse read',
                    ],
                ],
            ],
            'WhIssueGroup' => [
                'title' => 'จอง / เบิก / จ่าย',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'permission' => 'warehouse read',
                'sub_menu' => [
                    'WhReserve' => [
                        'title' => 'จองสินค้า',
                        'icon' => '',
                        'menu_parent' => 'WhIssueGroup',
                        'route_name' => 'warehouse.reserve.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhIssue' => [
                        'title' => 'เบิกเข้าผลิต',
                        'icon' => '',
                        'menu_parent' => 'WhIssueGroup',
                        'route_name' => 'warehouse.issue.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhReturn' => [
                        'title' => 'คืนเข้าคลัง',
                        'icon' => '',
                        'menu_parent' => 'WhIssueGroup',
                        'route_name' => 'warehouse.return.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhDispatch' => [
                        'title' => 'จ่ายสินค้าออก',
                        'icon' => '',
                        'menu_parent' => 'WhIssueGroup',
                        'route_name' => 'warehouse.dispatch.index',
                        'permission' => 'warehouse read',
                    ],
                ],
            ],
            'WhMoveGroup' => [
                'title' => 'ย้าย / ตรวจนับ / ปรับปรุง',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'permission' => 'warehouse read',
                'sub_menu' => [
                    'WhTransfer' => [
                        'title' => 'ย้ายคลัง / ย้ายจุดเก็บ',
                        'icon' => '',
                        'menu_parent' => 'WhMoveGroup',
                        'route_name' => 'warehouse.transfer.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhCount' => [
                        'title' => 'ตรวจนับสต๊อก',
                        'icon' => '',
                        'menu_parent' => 'WhMoveGroup',
                        'route_name' => 'warehouse.count.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhAdjust' => [
                        'title' => 'ปรับปรุงยอดสต๊อก',
                        'icon' => '',
                        'menu_parent' => 'WhMoveGroup',
                        'route_name' => 'warehouse.adjust.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhAdjustApprove' => [ // สิทธิ์อนุมัติปรับปรุงยอด = ติ๊กเมนูนี้ให้ role — 22/12/2569
                        'title' => 'อนุมัติปรับปรุงยอด',
                        'icon' => '',
                        'menu_parent' => 'WhMoveGroup',
                        'route_name' => 'warehouse.adjust-approve.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhPeriodClose' => [
                        'title' => 'ปิดงวดสต๊อก',
                        'icon' => '',
                        'menu_parent' => 'WhMoveGroup',
                        'route_name' => 'warehouse.period-close.index',
                        'permission' => 'warehouse read',
                    ],
                ],
            ],
            'WhStockGroup' => [
                'title' => 'สอบถามสต๊อก',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'permission' => 'warehouse read',
                'sub_menu' => [
                    'WhStockBalance' => [
                        'title' => 'ยอดคงเหลือ',
                        'icon' => '',
                        'menu_parent' => 'WhStockGroup',
                        'route_name' => 'warehouse.stock-balance.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhStockCard' => [
                        'title' => 'ความเคลื่อนไหวสินค้า (Stock Card)',
                        'icon' => '',
                        'menu_parent' => 'WhStockGroup',
                        'route_name' => 'warehouse.stock-card.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhLotTrace' => [
                        'title' => 'ติดตาม Lot',
                        'icon' => '',
                        'menu_parent' => 'WhStockGroup',
                        'route_name' => 'warehouse.lot-trace.index',
                        'permission' => 'warehouse read',
                    ],
                ],
            ],
            'WhReport' => [
                'title' => 'รายงานคลังสินค้า',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'route_name' => 'warehouse.report.index',
                'permission' => 'warehouse read',
            ],
            'WhSettingGroup' => [
                'title' => 'ตั้งค่าคลังสินค้า',
                'icon' => '',
                'menu_parent' => 'WarehouseGroup',
                'permission' => 'warehouse read',
                'sub_menu' => [
                    'WhSettingItem' => [ // ทะเบียนสินค้า / วัตถุดิบ tb_wh_item — 22/12/2569
                        'title' => 'ทะเบียนสินค้า / วัตถุดิบ',
                        'icon' => '',
                        'menu_parent' => 'WhSettingGroup',
                        'route_name' => 'warehouse.setting-item.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhSettingWarehouse' => [
                        'title' => 'คลังสินค้า',
                        'icon' => '',
                        'menu_parent' => 'WhSettingGroup',
                        'route_name' => 'warehouse.setting-warehouse.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhSettingLocation' => [
                        'title' => 'โซน / จุดเก็บ',
                        'icon' => '',
                        'menu_parent' => 'WhSettingGroup',
                        'route_name' => 'warehouse.setting-location.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhSettingUnit' => [
                        'title' => 'หน่วยนับ',
                        'icon' => '',
                        'menu_parent' => 'WhSettingGroup',
                        'route_name' => 'warehouse.setting-unit.index',
                        'permission' => 'warehouse read',
                    ],
                    'WhSettingMovement' => [
                        'title' => 'ประเภทการเคลื่อนไหว',
                        'icon' => '',
                        'menu_parent' => 'WhSettingGroup',
                        'route_name' => 'warehouse.setting-movement.index',
                        'permission' => 'warehouse read',
                    ],
                ],
            ],
        ],
    ],
    'Report' => [
        'title' => 'R-รายงาน',
        'icon' => 'ti-report',
        'route_name' => 'report.index',
        'permission' => 'report read',
    ],
    'MasterSettings' => [
        'type'  => 'header',
        'title' => 'Settings',
    ],
    // 'Permission' => [
    //     'title' => 'สิทธิ์การใช้งาน',
    //     'icon' => 'ti-shield-lock',
    //     'route_name' => 'permission.index',
    //     'permission' => 'permission read',
    // ],
    // 'LinkUser' => [
    //     'title' => 'User',
    //     'icon' => 'ti-id-badge',
    //     'url' => 'user', // ใช้ url ตรง เพราะ route name 'user' ซ้ำ (index + user/{id}) → route() ต้องการ id
    // ],

    'Department' => [
        'title' => 'แผนก',
        'icon' => 'ti-shopping-cart',
        'route_name' => 'department.index',
        'permission' => 'department read',
    ],

    // สถานะ Planning — ย้ายออกจากเมนูย่อย PL-แผนการผลิต มาเป็นเมนูด้านนอก ใต้แผนก — 20/08/2569
    'PlanningStatus' => [
        'title' => 'สถานะ Planning',
        'icon' => 'ti-list-check',
        'route_name' => 'production.planningstatus.index',
        'permission' => 'productionplanning read',
    ],

    // สถานะ QC (master) — ตาราง tb_qc_status — วางใต้เมนูสถานะ Planning — 09/09/2569
    'QcStatus' => [
        'title' => 'สถานะ QC',
        'icon' => 'ti-clipboard-check',
        'route_name' => 'qcstatus.index',
        'permission' => 'qcstatus read',
    ],

    // กะการผลิต (master) — ตาราง tb_work_shift — ใช้ในฟอร์มแก้ไข Planning Item — 10/11/2569
    'WorkShift' => [
        'title' => 'กะการผลิต',
        'icon' => 'ti-clock-hour-4',
        'route_name' => 'workshift.index',
        'permission' => 'workshift read',
    ],

    // ตั้งค่าเงื่อนไขราคา — แยกออกจาก modal ในหน้ากำหนดราคา มาเป็นเมนูของตัวเอง — 21/08/2569
    'PriceRule' => [
        'title' => 'ตั้งค่าเงื่อนไขราคา',
        'icon' => 'ti-adjustments-alt',
        'route_name' => 'pricerule.index',
        'permission' => 'pricerule read',
    ],

    // จัดการกลุ่มราคา (master) — ตาราง zcolorrate = ราคาขั้นต่ำกลุ่ม A/B/C ต่อรหัสสินค้า — 19/09/2569
    'ColorRate' => [
        'title' => 'จัดการกลุ่มราคา',
        'icon' => 'ti-layers-difference',
        'route_name' => 'colorrate.index',
        'permission' => 'colorrate read',
    ],

    // ราคาทุน (master) — ตาราง pdprice = ตัวตั้งต้นของราคาขาย 1/2/3 — 15/12/2569
    'PdPrice' => [
        'title' => 'ราคาทุน',
        'icon' => 'ti-coin',
        'route_name' => 'pdprice.index',
        'permission' => 'pdprice read',
    ],

    // TestMai (master) — ตาราง access_testmai = ใบเทส (TNet + SPdCode ใช้ที่จอ Test Price) — 15/12/2569
    'TestMai' => [
        'title' => 'TestMai',
        'icon' => 'ti-flask',
        'route_name' => 'testmai.index',
        'permission' => 'testmai read',
    ],

    // ตารางวันหยุดนักขัตฤกษ์ (master data) — เพิ่ม 01/09/2569
    'Holiday' => [
        'title' => 'วันหยุดนักขัตฤกษ์',
        'icon' => 'ti-calendar-event',
        'route_name' => 'holiday.index',
        'permission' => 'holiday read',
    ],

    'Machine' => [
        'title' => 'เครื่องจักร',
        'icon' => 'ti-tools',
        'route_name' => 'machine.index',
        'permission' => 'machine read',
    ],

    'ProdMethod' => [
        'title' => 'วิธีการผลิต',
        'icon' => 'ti-list-check',
        'route_name' => 'prodmethod.index',
        'permission' => 'prodmethod read',
    ],

    'Employee' => [
        'title' => 'พนักงาน',
        'icon' => 'ti-users',
        'route_name' => 'employee.index',
        'permission' => 'employee read',
    ],

    'Role' => [
        'title' => 'จัดการสิทธิ์',
        'icon' => 'ti-shield-lock',
        'route_name' => 'role.index',
        'permission' => 'role read',
    ],

    'Temp' => [
        'title' => 'Temperature',
        'icon' => 'ti-list',
        'route_name' => 'temp.index',
        'permission' => 'temp read',
    ],

    // หมายเหตุวางแผน (master) — ตาราง tb_planning_remark — เพิ่ม 08/09/2569
    'PlanningRemark' => [
        'title' => 'หมายเหตุวางแผน',
        'icon' => 'ti-notes',
        'route_name' => 'planningremark.index',
        'permission' => 'planningremark read',
    ],

    // ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก — ย้ายงานค้างจาก mmtt → tb_planning (07/12/2569)
    // วางล่างสุดของเมนู (ผู้ใช้สั่ง 07/12/2569)
    'SystemMigration' => [
        'title' => 'ย้ายฐานข้อมูลเปลี่ยนระบบครั้งแรก',
        'icon' => 'ti-database-import',
        'route_name' => 'systemmigration.index',
        'permission' => 'systemmigration read',
    ],

];
