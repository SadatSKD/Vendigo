<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class VendingMachine extends Model
{
    protected $fillable = ['code', 'name', 'location', 'latitude', 'longitude', 'model', 'contact_person', 'threshold', 'last_reported_at', 'last_stock_reported_at', 'is_active', 'deactivated_at', 'deactivated_by', 'deactivation_reason'];
    protected $casts = ['last_reported_at' => 'datetime', 'last_stock_reported_at' => 'datetime', 'deactivated_at' => 'datetime', 'is_active' => 'boolean', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7'];

    public function lifecycleLabel(): string
    {
        if ($this->is_active) return 'Active';
        if ($this->deactivated_at) return 'Deactivated';
        return $this->placementApplication()->exists() ? 'Awaiting activation' : 'Inactive - needs review';
    }

    public function lifecycleEvents(): HasMany { return $this->hasMany(MachineLifecycleEvent::class); }

    /** Open a real directions request. Google Maps selects the worker's current origin. */
    public function directionsUrl(): string
    {
        $destination = $this->latitude !== null && $this->longitude !== null
            ? $this->latitude.','.$this->longitude
            : $this->location;

        return 'https://www.google.com/maps/dir/?'.http_build_query([
            'api' => 1,
            'destination' => $destination,
            'travelmode' => 'driving',
            'dir_action' => 'navigate',
        ]);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'machine_product_stocks', 'vending_machine_id', 'product_id')->withPivot(['id', 'quantity', 'capacity', 'item_threshold'])->withTimestamps();
    }

    public function stocks(): HasMany { return $this->hasMany(MachineProductStock::class); }
    public function alerts(): HasMany { return $this->hasMany(LowStockAlert::class); }
    public function replenishments(): HasMany { return $this->hasMany(Replenishment::class); }
    public function placementApplication(): HasOne { return $this->hasOne(MachinePlacementApplication::class); }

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
