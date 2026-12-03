<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendigoSetting extends Model
{
    public const DEFAULT_THRESHOLD = 5;

    protected $fillable = ['default_low_stock_threshold', 'offline_after_hours'];

    /** The single merchant settings row (created with defaults when missing). */
    public static function current(): self
    {
        return static::query()->first()
            ?? static::create(['default_low_stock_threshold' => self::DEFAULT_THRESHOLD, 'offline_after_hours' => 2]);
    }

    public static function defaultThreshold(): int
    {
        return (int) (static::query()->value('default_low_stock_threshold') ?? self::DEFAULT_THRESHOLD);
    }
}
