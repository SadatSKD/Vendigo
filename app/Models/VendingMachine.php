<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VendingMachine extends Model
{
    protected $fillable = ['code', 'name', 'location', 'model', 'contact_person', 'threshold', 'last_reported_at', 'is_active'];
    protected $casts = ['last_reported_at' => 'datetime', 'is_active' => 'boolean'];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'machine_product_stocks', 'vending_machine_id', 'product_id')->withPivot(['id', 'quantity', 'capacity', 'item_threshold'])->withTimestamps();
    }

    public function stocks(): HasMany { return $this->hasMany(MachineProductStock::class); }
    public function alerts(): HasMany { return $this->hasMany(LowStockAlert::class); }
    public function replenishments(): HasMany { return $this->hasMany(Replenishment::class); }

    /** Number of tracked items at or below their effective threshold (item -> machine -> merchant default). */
    public function lowStockCount(int $merchantDefault): int
    {
        return $this->stocks->filter(
            fn ($stock) => (int) $stock->quantity <= (int) ($stock->item_threshold ?? $this->threshold ?? $merchantDefault)
        )->count();
    }

    public function outOfStockCount(): int
    {
        return $this->stocks->filter(fn ($stock) => (int) $stock->quantity <= 0)->count();
    }
}
