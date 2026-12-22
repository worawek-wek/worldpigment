<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** tb_wh_doc — หัวเอกสารคลัง (22/12/2569) · สร้าง/ยกเลิกผ่าน App\Services\WhStock เท่านั้น */
class WhDoc extends Model
{
    protected $table = 'tb_wh_doc';

    protected $guarded = [];

    public const POSTED = 'posted';
    public const VOID = 'void';
}
