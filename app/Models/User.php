<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Roles that manage machine details and replenishment; only admins change thresholds. */
    public const MANAGER_ROLES = ['admin', 'operator'];

    /** Only replenisher accounts may be assigned field work. */
    public const FIELD_ROLES = ['replenisher'];

    public function isManager(): bool
    {
        return in_array($this->role, self::MANAGER_ROLES, true);
    }

    /** New site hosts and older customer accounts may request a Vendigo machine. */
    public function canApplyForMachine(): bool
    {
        return in_array($this->role, ['site_host', 'user'], true);
    }

    public function placementApplications(): HasMany
    {
        return $this->hasMany(MachinePlacementApplication::class, 'applicant_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
