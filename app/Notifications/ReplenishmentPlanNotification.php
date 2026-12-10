<?php

namespace App\Notifications;

use App\Models\Replenishment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ReplenishmentPlanNotification extends Notification
{
    use Queueable;

    public function __construct(private Replenishment $task, private string $message) {}

    public function via(object $notifiable): array { return ['database']; }

    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->task->reference.': '.$this->message,
            'url' => route('field.stops'),
        ];
    }
}
