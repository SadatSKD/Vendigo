<?php

namespace App\Policies;

use App\Models\MachinePlacementApplication;
use App\Models\User;

class MachinePlacementApplicationPolicy
{
    public function view(User $user, MachinePlacementApplication $application): bool
    {
        return $user->isManager() || ($user->role === 'site_host' && $application->applicant_id === $user->id);
    }

    public function update(User $user, MachinePlacementApplication $application): bool
    {
        return $user->role === 'site_host' && $application->applicant_id === $user->id && $application->status === 'draft';
    }

    public function submit(User $user, MachinePlacementApplication $application): bool
    {
        return $this->update($user, $application);
    }

    public function withdraw(User $user, MachinePlacementApplication $application): bool
    {
        return $user->role === 'site_host' && $application->applicant_id === $user->id
            && in_array($application->status, ['draft', 'submitted', 'under_review', 'site_visit_scheduled', 'approved'], true);
    }

    public function review(User $user, MachinePlacementApplication $application): bool
    {
        return $user->isManager();
    }

    public function decide(User $user, MachinePlacementApplication $application): bool
    {
        return $user->role === 'admin';
    }

    public function install(User $user, MachinePlacementApplication $application): bool
    {
        return $user->role === 'admin';
    }
}
