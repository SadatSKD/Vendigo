<?php

namespace App\Services;

use App\Models\VendigoSetting;
use App\Models\VendingMachine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** One fleet calculation shared by the role homes and the full status page. */
class FleetSnapshotService
{
    public function __construct(private readonly MachineStatusService $statuses) {}

    public const LABELS = [
        MachineStatusService::NORMAL => 'Normal',
        MachineStatusService::OUT_OF_STOCK => 'Out of Stock',
        MachineStatusService::OFFLINE => 'Offline',
        MachineStatusService::NEEDS_RESTOCKING => 'Needs Restocking',
    ];

    /** @return array{machines: Collection, counts: array<string, int>, checkedAt: Carbon, offlineAfterHours: int} */
    public function current(): array
    {
        $settings = VendigoSetting::current();
        $checkedAt = now();
        $offlineAfterHours = max(1, (int) $settings->offline_after_hours);
        $counts = array_fill_keys(array_keys(self::LABELS), 0);

        $machines = VendingMachine::with('stocks')->where('is_active', true)->orderBy('name')->get();
        foreach ($machines as $machine) {
            foreach ($this->statuses->describe(
                $machine, (int) $settings->default_low_stock_threshold, $offlineAfterHours, $checkedAt
            ) as $key => $value) {
                $machine->{$key} = $value;
            }
            $counts[$machine->status]++;
        }

        return compact('machines', 'counts', 'checkedAt', 'offlineAfterHours');
    }
}
