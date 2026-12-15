<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * access_testmai — ใบเทส (สำเนาตาราง TestMai ของไฟล์ Access formula_2000.mdb)
 * เมนู Settings "TestMai" (15/12/2569)
 *
 * id (PK) · TestNo varchar(20) (ไม่ซ้ำ — กันที่แอป ไม่มี unique index) · ไม่มี timestamps
 * ใครใช้: จอ Test Price ใน /saleinfo (SPdCode + TNet → ราคา 1/2/3) · แท็บข้อมูล Access ท้ายหน้ากำหนดราคา
 */
class TestMai extends Model
{
    protected $table = 'access_testmai';

    public $timestamps = false;

    protected $guarded = [];

    /** คอลัมน์ธง '0'/'1' (มาตรฐาน/ข้อกำหนดสารเคมี) + ป้ายบนฟอร์ม */
    public const FLAGS = [
        'EN71'   => 'EN71',
        'AP89'   => 'AP89',
        'EU94'   => 'EU94',
        'JHOSPA' => 'JHOSPA',
        'EU2002' => 'EU2002',
        'ROH52'  => 'ROH52',
        'MAT10'  => 'MAT10',
        'NA'     => 'NA',
    ];
}
