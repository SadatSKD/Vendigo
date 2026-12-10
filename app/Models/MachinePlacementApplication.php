<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MachinePlacementApplication extends Model
{
    public const STATUSES = ['draft', 'submitted', 'under_review', 'site_visit_scheduled', 'approved', 'rejected', 'installation_scheduled', 'installed', 'withdrawn'];
    public const OPEN_STATUSES = ['submitted', 'under_review', 'site_visit_scheduled', 'approved', 'installation_scheduled'];
    // Operators assess sites through the visit stage. Later stages belong to the admin workflow.
    public const ASSESSMENT_STATUSES = ['submitted', 'under_review', 'site_visit_scheduled'];
    public const VENUE_TYPES = ['office', 'university', 'hospital', 'residential', 'retail', 'other'];
    public const VISITOR_BANDS = ['under_50', '50_149', '150_299', '300_plus', 'unsure'];
    public const PRODUCT_PREFERENCES = ['snacks', 'drinks', 'healthy', 'coffee', 'other'];

    protected $fillable = [
        'reference', 'applicant_id', 'status', 'venue_name', 'venue_type', 'address', 'area', 'city',
        'floor_landmark', 'latitude', 'longitude', 'site_contact_name', 'site_contact_phone',
        'daily_visitors_band', 'power_available', 'access_hours', 'placement_notes',
        'preferred_products', 'image_url', 'image_public_id', 'submitted_at', 'reviewed_at',
        'site_visit_at', 'installation_at', 'reviewed_by', 'decision_reason', 'vending_machine_id',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7',
            'preferred_products' => 'array',
            'submitted_at' => 'datetime', 'reviewed_at' => 'datetime',
            'site_visit_at' => 'datetime', 'installation_at' => 'datetime',
        ];
    }

    public function applicant(): BelongsTo { return $this->belongsTo(User::class, 'applicant_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function machine(): BelongsTo { return $this->belongsTo(VendingMachine::class, 'vending_machine_id'); }
    public function events(): HasMany { return $this->hasMany(MachinePlacementEvent::class, 'application_id'); }

    public function label(): string
    {
        return str_replace('_', ' ', ucfirst($this->status));
    }
}
