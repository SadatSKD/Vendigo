<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LowStockAlert extends Model
{
    protected $fillable = ['vending_machine_id', 'product_id', 'quantity_at_trigger', 'threshold_at_trigger', 'severity', 'status', 'triggered_at', 'resolved_at'];
    protected $casts = ['triggered_at' => 'datetime', 'resolved_at' => 'datetime'];
    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
