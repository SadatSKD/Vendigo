<?php

namespace App\Services;

use App\Models\VendingMachine;
use Illuminate\Support\Carbon;

class MachineStatusService
{
    public const NORMAL = 'normal';

    public const OUT_OF_STOCK = 'out_of_stock';

    public const OFFLINE = 'offline';

    public const NEEDS_RESTOCKING = 'needs_restocking';

    /**
     * Describe one machine using its latest report and current stock.
     * Offline takes priority because stock readings may be stale when a machine stops reporting.
     *
     * @return array{status: string, out_count: int, low_count: int}
     */
    public function describe(VendingMachine $machine, int $defaultThreshold, int $offlineAfterHours, ?Carbon $now = null): array
    {
        $machine->loadMissing('stocks');

        $outCount = $machine->outOfStockCount();
        $lowCount = $machine->lowStockCount($defaultThreshold);
        $cutoff = ($now ?? now())->copy()->subHours(max(1, $offlineAfterHours));

        // A new machine gets one reporting window before its first report is considered late.
        $lastContact = $machine->last_reported_at ?? $machine->created_at;

        if ($lastContact === null || $lastContact->lessThanOrEqualTo($cutoff)) {
            $status = self::OFFLINE;
        } elseif ($outCount > 0) {
            $status = self::OUT_OF_STOCK;
        } elseif ($lowCount > 0) {
            $status = self::NEEDS_RESTOCKING;
        } else {
            $status = self::NORMAL;
        }

        return [
            'status' => $status,
            'out_count' => $outCount,
            'low_count' => $lowCount,
        ];
    }
}
