<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MachineStockReport extends Model
{
    protected $guarded = [];
    protected $casts = ['observed_at' => 'datetime', 'received_at' => 'datetime'];
}
