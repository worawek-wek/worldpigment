<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * pdprice — ราคาทุนต่อรหัสสินค้า (เดิมชื่อ access_pdprice — เปลี่ยนชื่อ 15/12/2569)
 *
 * InnoDB: id (PK) · PdCode varchar(17) (ไม่ซ้ำ — กันที่แอป ไม่มี unique index) · Price decimal(19,4)
 * ไม่มี timestamps
 *
 * ใครใช้ค่านี้บ้าง: ProductPriceService (ราคาขาย 1/2/3 + DB) ⇒ กล่องราคาใบสั่งซื้อ / ด่านราคา /
 * ฟอร์ม MK / ฟอร์มอนุมัติ / กำหนดราคา / รายงานราคา
 */
class PdPrice extends Model
{
    protected $table = 'pdprice';

    public $timestamps = false;

    protected $guarded = [];
}
