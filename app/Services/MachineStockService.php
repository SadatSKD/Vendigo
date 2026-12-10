<?php

namespace App\Services;

use App\Models\MachineApiCredential;
use App\Models\MachineProductStock;
use App\Models\MachineStockEntry;
use App\Models\MachineStockReport;
use App\Models\User;
use App\Models\VendingMachine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MachineStockService
{
    /** Record a balance that was set while creating a machine. Call inside the create transaction. */
    public function recordInitial(MachineProductStock $stock, ?int $actorId = null): void
    {
        $this->record($stock, null, (int) $stock->quantity, 'initial', (string) Str::uuid(), 'Initial machine stock', $actorId);
    }

    /** This method also serves replenishment completion, which already owns its transaction and row locks. */
    public function record(
        MachineProductStock $stock,
        ?int $before,
        int $after,
        string $source,
        string $batchId,
        ?string $reason = null,
        ?int $actorId = null,
        ?int $credentialId = null,
        ?int $replenishmentId = null,
        ?int $reportId = null,
        ?Carbon $observedAt = null
    ): MachineStockEntry {
        $now = now();
        return MachineStockEntry::create([
            'batch_id' => $batchId,
            'vending_machine_id' => $stock->vending_machine_id,
            'product_id' => $stock->product_id,
            'machine_product_stock_id' => $stock->id,
            'product_name' => $stock->product()->value('name') ?? 'Former product',
            'source' => $source,
            'quantity_before' => $before,
            'quantity_after' => $after,
            'delta' => $before === null ? null : $after - $before,
            'capacity_at_entry' => $stock->capacity,
            'reason' => $reason,
            'actor_user_id' => $actorId,
            'machine_api_credential_id' => $credentialId,
            'replenishment_id' => $replenishmentId,
            'machine_stock_report_id' => $reportId,
            'observed_at' => $observedAt ?? $now,
            'received_at' => $now,
        ]);
    }

    /** Set observed counts; expected quantities prevent a stale form overwriting field work. */
    public function recordManual(VendingMachine $machine, User $actor, array $items, string $reason, LowStockAlertService $alerts): int
    {
        return DB::transaction(function () use ($machine, $actor, $items, $reason, $alerts) {
            VendingMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            $selected = collect($items)->filter(fn ($item) => isset($item['quantity']) && $item['quantity'] !== '');
            if ($selected->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Enter at least one new count.']);
            }
            $stocks = MachineProductStock::where('vending_machine_id', $machine->id)
                ->whereIn('id', $selected->keys())->lockForUpdate()->get()->keyBy('id');
            if ($stocks->count() !== $selected->count()) {
                throw ValidationException::withMessages(['items' => 'One or more items no longer belong to this machine. Refresh the form.']);
            }
            $batchId = (string) Str::uuid();
            foreach ($selected as $id => $item) {
                $stock = $stocks[$id];
                $before = (int) $stock->quantity;
                if ($before !== (int) $item['expected_quantity']) {
                    throw ValidationException::withMessages(['items.'.$id.'.quantity' => 'This count changed since the form opened. Refresh and review it.']);
                }
                $after = (int) $item['quantity'];
                if ($after > (int) $stock->capacity) {
                    throw ValidationException::withMessages(['items.'.$id.'.quantity' => 'Count cannot exceed this item’s capacity.']);
                }
                $stock->update(['quantity' => $after]);
                $this->record($stock, $before, $after, 'manual', $batchId, $reason, $actor->id);
            }
            $alerts->sync($machine->id);
            return $selected->count();
        });
    }

    /** Accept an all-item machine snapshot exactly once. */
    public function acceptReport(VendingMachine $machine, MachineApiCredential $credential, array $data, LowStockAlertService $alerts): array
    {
        $observed = Carbon::parse($data['reported_at'])->utc();
        $items = collect($data['items'])->sortBy('product_id')->values();
        $hash = hash('sha256', json_encode([$observed->toIso8601String(), $items->all()], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($machine, $credential, $data, $items, $observed, $hash, $alerts) {
            $locked = VendingMachine::whereKey($machine->id)->lockForUpdate()->firstOrFail();
            $currentCredential = $credential->fresh();
            abort_unless($locked->is_active && $currentCredential && !$currentCredential->revoked_at,
                403, 'Machine reporting is disabled.');
            $existing = MachineStockReport::where('vending_machine_id', $machine->id)->where('report_id', $data['report_id'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->payload_hash, $hash), 409, 'Report ID was already used for different content.');
                return ['report_id' => $existing->report_id, 'accepted_items' => $existing->item_count,
                    'received_at' => $existing->received_at->toIso8601String(), 'duplicate' => true];
            }
            abort_if($observed->greaterThan(now()->addMinutes(5)), 422, 'Report time is too far in the future.');
            abort_if($locked->last_stock_reported_at && $observed->lessThanOrEqualTo($locked->last_stock_reported_at),
                409, 'A newer stock report was already accepted.');
            abort_if(MachineStockEntry::where('vending_machine_id', $machine->id)
                ->whereIn('source', ['manual', 'replenishment'])->where('received_at', '>', $observed)->exists(),
                409, 'A newer staff stock change exists. Refresh the machine before reporting.');

            $stocks = MachineProductStock::where('vending_machine_id', $machine->id)->lockForUpdate()->get()->keyBy('product_id');
            $ids = $items->pluck('product_id');
            if ($ids->count() !== $ids->unique()->count() || $ids->sort()->values()->all() !== $stocks->keys()->sort()->values()->all()) {
                throw ValidationException::withMessages(['items' => 'Report exactly one count for every configured product.']);
            }
            foreach ($items as $item) {
                if ((int) $item['quantity'] > (int) $stocks[$item['product_id']]->capacity) {
                    throw ValidationException::withMessages(['items' => 'A count exceeds its machine capacity.']);
                }
            }

            $received = now();
            $report = MachineStockReport::create([
                'vending_machine_id' => $machine->id, 'machine_api_credential_id' => $credential->id,
                'report_id' => $data['report_id'], 'payload_hash' => $hash,
                'observed_at' => $observed, 'received_at' => $received, 'item_count' => $items->count(),
            ]);
            $batchId = (string) Str::uuid();
            foreach ($items as $item) {
                $stock = $stocks[$item['product_id']];
                $before = (int) $stock->quantity;
                $after = (int) $item['quantity'];
                $stock->update(['quantity' => $after]);
                $this->record($stock, $before, $after, 'device', $batchId, null, null, $credential->id, null, $report->id, $observed);
            }
            $locked->update(['last_reported_at' => $received, 'last_stock_reported_at' => $observed]);
            $credential->update(['last_used_at' => $received]);
            $alerts->sync($machine->id);
            return ['report_id' => $report->report_id, 'accepted_items' => $items->count(),
                'received_at' => $received->toIso8601String(), 'duplicate' => false];
        });
    }
}
