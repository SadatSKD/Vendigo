<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LowStockAlertEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['actor_user_id', 'action', 'from_status', 'to_status', 'quantity', 'threshold', 'reason', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function alert(): BelongsTo { return $this->belongsTo(LowStockAlert::class, 'low_stock_alert_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_user_id'); }
}
