<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachinePlacementEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['application_id', 'actor_id', 'from_status', 'to_status', 'public_message', 'internal_note'];

    protected function casts(): array { return ['created_at' => 'datetime']; }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}
