<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReplenishmentItem extends Model
{
    protected $fillable = ['replenishment_id', 'product_id', 'quantity_before', 'quantity_added', 'quantity_after', 'actual_quantity_added', 'checked_at', 'checked_by', 'exception_reason', 'machine_product_stock_id', 'low_stock_alert_id', 'suggested_quantity', 'planned_quantity', 'planning_note'];
    protected $casts = ['checked_at' => 'datetime'];
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
