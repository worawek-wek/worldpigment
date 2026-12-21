<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** tb_wh_location — จุดเก็บในคลัง (คลัง → โซน → จุดเก็บ) (ระบบคลังสินค้า, 21/12/2569) */
class WhLocation extends Model
{
    protected $table = 'tb_wh_location';

    protected $guarded = [];

    public function warehouse()
    {
        return $this->belongsTo(WhWarehouse::class, 'warehouse_id');
    }
}
