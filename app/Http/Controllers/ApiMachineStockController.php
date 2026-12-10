<?php

namespace App\Http\Controllers;

use App\Models\MachineApiCredential;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use App\Services\MachineStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApiMachineStockController extends Controller
{
    public function store(Request $request, MachineStockService $stocks, LowStockAlertService $alerts)
    {
        $data = $request->validate([
            'report_id' => ['required', 'uuid'],
            'reported_at' => ['required', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:product_id,quantity'],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ]);
        /** @var MachineApiCredential $credential */
        $credential = $request->attributes->get('machine_credential');
        return response()->json($stocks->acceptReport($credential->machine, $credential, $data, $alerts));
    }

    public function heartbeat(Request $request)
    {
        /** @var MachineApiCredential $credential */
        $credential = $request->attributes->get('machine_credential');
        $received = DB::transaction(function () use ($credential) {
            $machine = VendingMachine::whereKey($credential->vending_machine_id)->lockForUpdate()->firstOrFail();
            $currentCredential = $credential->fresh();
            abort_unless($machine->is_active && $currentCredential && !$currentCredential->revoked_at,
                403, 'Machine reporting is disabled.');
            $received = now();
            $machine->update(['last_reported_at' => $received]);
            $credential->update(['last_used_at' => $received]);
            return $received;
        });
        return response()->json(['message' => 'Heartbeat accepted.', 'received_at' => $received->toIso8601String()]);
    }
}
