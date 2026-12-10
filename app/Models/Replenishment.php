<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Replenishment extends Model
{
    protected $fillable = ['reference', 'vending_machine_id', 'assigned_to', 'completed_by', 'status', 'service_date', 'assigned_at', 'completed_at', 'cancelled_at', 'cancelled_by', 'cancellation_reason', 'duration_minutes', 'notes', 'open_machine_key', 'planning_source', 'plan_version', 'needs_review', 'planned_at', 'plan_edited_by'];
    protected $casts = ['service_date' => 'date', 'assigned_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'planned_at' => 'datetime', 'needs_review' => 'boolean'];
    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function replenisher(): BelongsTo { return $this->belongsTo(User::class, 'completed_by'); }
    public function items(): HasMany { return $this->hasMany(ReplenishmentItem::class); }
}
