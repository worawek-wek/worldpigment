<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Expression;

/**
 * ตัวช่วย join ข้าม charset (10/12/2569)
 *
 * ตาราง legacy (customer / morder / suborder / emp / uprice …) เป็น utf8mb3_unicode_ci
 * ส่วนตารางใหม่ (tb_* / testmain / nc …) เป็น utf8mb4_unicode_ci
 * ถ้าเทียบคอลัมน์ utf8mb4 กับคอลัมน์ utf8mb3 ตรง ๆ MariaDB จะแปลงฝั่ง utf8mb3 ขึ้นเป็น utf8mb4
 * แล้วใช้ index ของตาราง legacy ไม่ได้ → สแกนทั้งตารางต่อแถว (เช่น testmain → customer ~2 วินาที)
 *
 * ใช้ครอบคอลัมน์ฝั่ง utf8mb4 ตอน join เข้าตาราง legacy:
 *   ->leftJoin('customer as c', 'c.code', '=', LegacyCharset::col('t.custno'))
 *
 * ⚠ ใช้กับคอลัมน์ที่เป็นรหัส/เลขที่ (ASCII) เท่านั้น — ตัวอักษร 4 ไบต์ (emoji) แปลงเป็น utf8mb3 ไม่ได้
 * ⚠ ต้องระบุ COLLATE ด้วย ไม่งั้น error 1267 (utf8mb3_general_ci ปนกับ utf8mb3_unicode_ci)
 */
class LegacyCharset
{
    /** ข้อความ SQL ของคอลัมน์ที่แปลงเป็น charset ของตาราง legacy แล้ว — ใช้ใน raw SQL */
    public static function sql(string $column): string
    {
        return "CONVERT({$column} USING utf8mb3) COLLATE utf8mb3_unicode_ci";
    }

    /** เหมือน sql() แต่คืนเป็น Expression — ใช้เป็นอาร์กิวเมนต์ของ join() / leftJoin() */
    public static function col(string $column): Expression
    {
        return DB::raw(self::sql($column));
    }
}
