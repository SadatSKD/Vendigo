<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LowStockAlert extends Model
{
    protected $fillable = ['vending_machine_id', 'product_id', 'machine_product_stock_id', 'open_stock_key',
        'quantity_at_trigger', 'threshold_at_trigger', 'current_quantity', 'current_threshold', 'last_checked_at',
        'severity', 'status', 'triggered_at', 'resolved_at', 'acknowledged_by', 'acknowledged_at', 'resolution_reason'];
    protected $casts = ['triggered_at' => 'datetime', 'resolved_at' => 'datetime',
        'acknowledged_at' => 'datetime', 'last_checked_at' => 'datetime'];
    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function acknowledger(): BelongsTo { return $this->belongsTo(User::class, 'acknowledged_by'); }
    public function events(): HasMany { return $this->hasMany(LowStockAlertEvent::class); }
}
