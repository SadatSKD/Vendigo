<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReplenishmentItem extends Model
{
    protected $fillable = ['replenishment_id', 'product_id', 'quantity_before', 'quantity_added', 'quantity_after', 'actual_quantity_added', 'checked_at', 'checked_by', 'exception_reason'];
    protected $casts = ['checked_at' => 'datetime'];
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
