<?php

namespace App\Notifications;

use App\Models\MachinePlacementApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PlacementUpdateNotification extends Notification
{
    use Queueable;

    public function __construct(private MachinePlacementApplication $application, private string $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'reference' => $this->application->reference,
            'message' => $this->message,
            'url' => $notifiable->role === 'site_host'
                ? route('applications.show', $this->application)
                : route('placement.show', $this->application),
        ];
    }
}
