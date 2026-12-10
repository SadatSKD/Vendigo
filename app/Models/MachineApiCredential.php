<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineApiCredential extends Model
{
    protected $guarded = [];
    protected $hidden = ['token_hash'];
    protected $casts = ['revoked_at' => 'datetime', 'last_used_at' => 'datetime'];

    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
}
