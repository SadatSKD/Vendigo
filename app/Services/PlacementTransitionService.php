<?php

namespace App\Services;

use App\Models\MachinePlacementApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PlacementTransitionService
{
    private const ALLOWED = [
        'draft' => ['submitted', 'withdrawn'],
        'submitted' => ['under_review', 'withdrawn'],
        'under_review' => ['site_visit_scheduled', 'approved', 'rejected', 'withdrawn'],
        'site_visit_scheduled' => ['under_review', 'approved', 'rejected', 'withdrawn'],
        'approved' => ['installation_scheduled', 'withdrawn'],
        'installation_scheduled' => ['installed'],
    ];

    /** Change state and append its audit event atomically, even if another staff member acts at the same time. */
    public function change(MachinePlacementApplication $application, string $to, User $actor, string $publicMessage, ?string $internalNote = null, array $attributes = []): MachinePlacementApplication
    {
        return DB::transaction(function () use ($application, $to, $actor, $publicMessage, $internalNote, $attributes) {
            $locked = MachinePlacementApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless(in_array($to, self::ALLOWED[$locked->status] ?? [], true), 409, 'This application has moved to another stage. Refresh and try again.');
            $from = $locked->status;
            $locked->fill(array_merge($attributes, ['status' => $to]))->save();
            $locked->events()->create([
                'actor_id' => $actor->id,
                'from_status' => $from,
                'to_status' => $to,
                'public_message' => $publicMessage,
                'internal_note' => $internalNote,
            ]);

            return $locked;
        });
    }
}
