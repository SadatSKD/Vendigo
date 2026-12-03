<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReplenishmentController extends Controller
{
    /** History date: when it was completed, or when it was created if still pending. */
    private const DATE_SQL = 'COALESCE(replenishments.completed_at, replenishments.created_at)';

    public function index(Request $request)
    {
        $records = $this->filtered($request)
            ->with(['machine', 'assignee', 'replenisher'])
            ->withCount('items')
            ->withSum('items as units', 'quantity_added')
            ->orderByRaw(self::DATE_SQL.' desc')
            ->orderByDesc('replenishments.id')
            ->paginate(12)
            ->withQueryString();

        $completed = Replenishment::where('status', 'completed');
        $stats = [
            'total' => Replenishment::count(),
            'units' => (int) DB::table('replenishment_items')
                ->join('replenishments', 'replenishments.id', '=', 'replenishment_items.replenishment_id')
                ->where('replenishments.status', 'completed')
                ->sum('replenishment_items.quantity_added'),
            'duration' => (int) round((clone $completed)->avg('duration_minutes') ?? 0),
            'pending' => Replenishment::where('status', 'pending')->count(),
        ];

        $machines = VendingMachine::orderBy('name')->get();
        $replenishers = $this->fieldStaff();

        return view('replenishments.index', compact('records', 'stats', 'machines', 'replenishers'));
    }

    /** Generate one pending task per machine that has open low-stock alerts. */
    public function generate(LowStockAlertService $service)
    {
        $service->sync();
        $alerts = LowStockAlert::whereIn('status', ['active', 'acknowledged'])->get();
        $created = 0;

        foreach ($alerts->groupBy('vending_machine_id') as $machineId => $machineAlerts) {
            if (Replenishment::where('vending_machine_id', $machineId)->where('status', 'pending')->exists()) {
                continue;
            }

            DB::transaction(function () use ($machineId, $machineAlerts, &$created) {
                $record = Replenishment::create(['reference' => $this->newReference(), 'vending_machine_id' => $machineId, 'status' => 'pending']);

                foreach ($machineAlerts as $alert) {
                    $stock = MachineProductStock::where('vending_machine_id', $machineId)->where('product_id', $alert->product_id)->first();
                    if (!$stock) {
                        continue;
                    }
                    $add = max(0, $stock->capacity - $stock->quantity);
                    if ($add === 0) {
                        continue;
                    }
                    $record->items()->create(['product_id' => $stock->product_id, 'quantity_before' => $stock->quantity, 'quantity_added' => $add, 'quantity_after' => $stock->quantity + $add]);
                }

                if ($record->items()->exists()) {
                    $created++;
                } else {
                    $record->delete();
                }
            });
        }

        return redirect()->route('replenishments.index')->with('success', $created ? "$created replenishment task(s) generated." : 'No new tasks needed. Existing pending tasks were kept.');
    }

    public function show(Replenishment $replenishment)
    {
        $replenishment->load(['machine', 'assignee', 'replenisher', 'items.product']);
        $replenishers = $this->fieldStaff();

        // Current stock per product, so the form can cap what can still fit in each slot.
        $stocks = MachineProductStock::where('vending_machine_id', $replenishment->vending_machine_id)->get()->keyBy('product_id');

        return view('replenishments.show', compact('replenishment', 'replenishers', 'stocks'));
    }

    public function assign(Request $request, Replenishment $replenishment)
    {
        abort_unless($replenishment->status === 'pending', 422, 'Only pending tasks can be assigned.');
        $data = $request->validate([
            'assigned_to' => ['required', Rule::exists('users', 'id')->whereIn('role', User::FIELD_ROLES)],
        ]);
        $replenishment->update(['assigned_to' => $data['assigned_to'], 'assigned_at' => now()]);

        return back()->with('success', 'Replenishment task assigned.');
    }

    public function complete(Request $request, Replenishment $replenishment, LowStockAlertService $service)
    {
        abort_unless($replenishment->status === 'pending', 422, 'This task is already completed.');
        $user = $request->user();
        abort_unless($user->isManager() || (int) $replenishment->assigned_to === (int) $user->id, 403);

        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['required', 'integer', 'min:0'],
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($replenishment, $data, $user) {
            foreach ($replenishment->items as $item) {
                $add = (int) ($data['items'][$item->id] ?? $item->quantity_added);
                $stock = MachineProductStock::where('vending_machine_id', $replenishment->vending_machine_id)
                    ->where('product_id', $item->product_id)->lockForUpdate()->first();
                if (!$stock) {
                    continue; // slot was removed from the machine after the task was generated
                }
                $before = (int) $stock->quantity;
                $stock->quantity = min((int) $stock->capacity, $before + $add);
                $stock->save();
                $item->update(['quantity_before' => $before, 'quantity_added' => $stock->quantity - $before, 'quantity_after' => $stock->quantity]);
            }

            $replenishment->update([
                'status' => 'completed',
                'completed_by' => $user->id,
                'completed_at' => now(),
                'duration_minutes' => $data['duration_minutes'],
                'notes' => $data['notes'] ?? null,
            ]);
        });

        $service->sync();

        return redirect()->route('replenishments.show', $replenishment)->with('success', 'Replenishment completed and stock updated.');
    }

    /** CSV of completed replenishments, honouring the same filters as the history page. */
    public function export(Request $request)
    {
        $records = $this->filtered($request)
            ->where('replenishments.status', 'completed')
            ->with(['machine', 'replenisher', 'items.product'])
            ->orderByRaw(self::DATE_SQL.' desc')
            ->get();

        $callback = function () use ($records) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Reference', 'Machine', 'Replenisher', 'Completed At', 'Item', 'Before', 'Added', 'After', 'Duration (min)', 'Notes']);
            foreach ($records as $record) {
                foreach ($record->items as $item) {
                    fputcsv($out, [
                        $record->reference,
                        $this->csvSafe($record->machine->name),
                        $this->csvSafe($record->replenisher?->name ?? '-'),
                        $record->completed_at?->toDateTimeString(),
                        $this->csvSafe($item->product->name),
                        $item->quantity_before,
                        $item->quantity_added,
                        $item->quantity_after,
                        $record->duration_minutes,
                        $this->csvSafe($record->notes),
                    ]);
                }
            }
            fclose($out);
        };

        return response()->streamDownload($callback, 'vendigo-replenishment-history.csv', ['Content-Type' => 'text/csv']);
    }

    /** Search by reference / machine / item / person, filter by machine, person, status and date. */
    private function filtered(Request $request): Builder
    {
        $query = Replenishment::query()->select('replenishments.*');

        if (in_array($request->query('status'), ['pending', 'completed'], true)) {
            $query->where('replenishments.status', $request->query('status'));
        }
        if ($request->filled('machine')) {
            $query->where('replenishments.vending_machine_id', $request->integer('machine'));
        }
        if ($request->filled('replenisher')) {
            $person = $request->integer('replenisher');
            $query->where(fn ($q) => $q->where('replenishments.completed_by', $person)->orWhere('replenishments.assigned_to', $person));
        }
        if ($this->validDate($request->query('from'))) {
            $query->whereRaw('DATE('.self::DATE_SQL.') >= ?', [$request->query('from')]);
        }
        if ($this->validDate($request->query('to'))) {
            $query->whereRaw('DATE('.self::DATE_SQL.') <= ?', [$request->query('to')]);
        }
        if ($request->filled('q')) {
            $term = '%'.$request->string('q')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('replenishments.reference', 'like', $term)
                ->orWhereHas('machine', fn ($m) => $m->where('name', 'like', $term)->orWhere('code', 'like', $term))
                ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', $term))
                ->orWhereHas('replenisher', fn ($u) => $u->where('name', 'like', $term))
                ->orWhereHas('assignee', fn ($u) => $u->where('name', 'like', $term)));
        }

        return $query;
    }

    /** Stop spreadsheet apps from running user-entered text as a formula. */
    private function csvSafe(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function validDate(?string $value): bool
    {
        return $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    private function fieldStaff()
    {
        return User::whereIn('role', User::FIELD_ROLES)->orderBy('name')->get();
    }

    private function newReference(): string
    {
        do {
            $reference = 'RH-'.strtoupper(Str::random(6));
        } while (Replenishment::where('reference', $reference)->exists());

        return $reference;
    }
}
