<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineLifecycleEvent extends Model
{
    protected $fillable = ['actor_id', 'action', 'was_active', 'is_active', 'reason'];
    protected $casts = ['was_active' => 'boolean', 'is_active' => 'boolean'];
    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}
