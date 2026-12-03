<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MachineProductStock extends Model
{
    protected $fillable = ['vending_machine_id', 'product_id', 'quantity', 'capacity', 'item_threshold'];
    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }

    /**
     * Threshold priority: item override -> machine threshold -> merchant default.
     * Pass the merchant default when looping to avoid one settings query per row.
     */
    public function effectiveThreshold(?int $merchantDefault = null): int
    {
        $machine = $this->relationLoaded('machine') ? $this->machine : $this->machine()->first();

        return (int) ($this->item_threshold ?? $machine?->threshold ?? $merchantDefault ?? VendigoSetting::defaultThreshold());
    }

    public function isLow(?int $merchantDefault = null): bool
    {
        return $this->quantity <= $this->effectiveThreshold($merchantDefault);
    }
}
