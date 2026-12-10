<?php

namespace App\Notifications;

use App\Models\VendingMachine;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MachineDeactivatedNotification extends Notification
{
    use Queueable;

    public function __construct(private VendingMachine $machine) {}
    public function via(object $notifiable): array { return ['database']; }
    public function toArray(object $notifiable): array
    {
        return [
            'message' => $this->machine->code.' was deactivated. Its pending restock stop was cancelled.',
            'url' => route('field.stops'),
        ];
    }
}
