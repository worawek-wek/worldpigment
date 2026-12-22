<?php

namespace App\Services;

/** เงื่อนไขสต๊อกไม่ผ่าน (ของไม่พอ ฯลฯ) — ข้อความแสดงให้ผู้ใช้ได้ · โยนในทรานแซกชันเพื่อให้ rollback ทั้งเอกสาร */
class WhStockException extends \RuntimeException
{
}
