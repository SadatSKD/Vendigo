<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use App\Services\GoogleRoutesService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReplenishmentController extends Controller
{
    /** History date: when it was completed, or when it was created if still pending. */
    private const DATE_SQL = 'COALESCE(replenishments.completed_at, replenishments.created_at)';

    public function index(Request $request)
    {
        $pendingTasks = Replenishment::with(['machine', 'assignee'])->withCount('items')
            ->where('status', 'pending')->oldest()->get();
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

        return view('replenishments.index', compact('pendingTasks', 'records', 'stats', 'machines', 'replenishers'));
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
        // Field workers may open only their own stop, including its completed record.
        $user = request()->user();
        abort_unless($user->isManager() || ($user->role === 'replenisher' && (int) $replenishment->assigned_to === (int) $user->id), 403);
        $replenishment->load(['machine', 'assignee', 'replenisher', 'items.product']);
        $replenishers = $user->isManager() ? $this->fieldStaff() : collect();

        // Current stock per product, so the form can cap what can still fit in each slot.
        $stocks = MachineProductStock::where('vending_machine_id', $replenishment->vending_machine_id)->get()->keyBy('product_id');

        return view('replenishments.show', compact('replenishment', 'replenishers', 'stocks'));
    }

    public function assign(Request $request, Replenishment $replenishment)
    {
        $data = $request->validate([
            'assigned_to' => ['required', Rule::exists('users', 'id')->whereIn('role', User::FIELD_ROLES)],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($replenishment, $data) {
            $task = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            abort_unless($task->status === 'pending', 422, 'Only pending tasks can be assigned.');

            // A new worker must not inherit another person's unfinished checklist.
            if ($task->assigned_to !== null && (int) $task->assigned_to !== (int) $data['assigned_to']) {
                $task->items()->update(['actual_quantity_added' => null, 'checked_at' => null, 'checked_by' => null, 'exception_reason' => null]);
            }
            $task->update([
                'assigned_to' => $data['assigned_to'],
                'assigned_at' => now(),
                'service_date' => $data['service_date'] ?? now('Asia/Dhaka')->toDateString(),
            ]);
        });

        return back()->with('success', 'Replenishment task assigned.');
    }

    /** Save a partial checklist without changing the machine's stock. */
    public function saveProgress(Request $request, Replenishment $replenishment)
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $replenishment, $user) {
            $task = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeStop($task, $user);
            abort_unless($task->status === 'pending', 422, 'This task is already completed.');
            $task->load('items');
            $lines = $this->validatedLines($request, $task, false);

            foreach ($task->items as $item) {
                $line = $lines[$item->id];
                $item->update([
                    'actual_quantity_added' => $line['quantity'],
                    'checked_at' => $line['checked'] ? now() : null,
                    'checked_by' => $line['checked'] ? $user->id : null,
                    'exception_reason' => $line['checked'] ? $line['exception_reason'] : null,
                ]);
            }
        });

        return back()->with('success', 'Checklist progress saved. Machine stock has not changed yet.');
    }

    public function complete(Request $request, Replenishment $replenishment, LowStockAlertService $service)
    {
        abort_unless($replenishment->status === 'pending', 422, 'This task is already completed.');
        $user = $request->user();
        $this->authorizeStop($replenishment, $user);

        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $replenishment, $data, $user) {
            // Lock the task itself so two simultaneous submissions cannot both add stock.
            $locked = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 422, 'This task is already completed.');
            $this->authorizeStop($locked, $user);
            $locked->load('items');
            $lines = $this->validatedLines($request, $locked, true);

            foreach ($locked->items as $item) {
                $add = $lines[$item->id]['quantity'];
                $stock = MachineProductStock::where('vending_machine_id', $locked->vending_machine_id)
                    ->where('product_id', $item->product_id)->lockForUpdate()->first();
                if (!$stock) {
                    throw ValidationException::withMessages(['items.'.$item->id => 'This slot was removed. Ask the operator to review the task.']);
                }
                $before = (int) $stock->quantity;
                if ($add > (int) $stock->capacity - $before) {
                    throw ValidationException::withMessages(['items.'.$item->id => 'The slot no longer has room for that many units. Refresh and adjust the quantity.']);
                }
                $stock->quantity = $before + $add;
                $stock->save();
                $item->update([
                    'quantity_before' => $before,
                    'quantity_added' => $add,
                    'quantity_after' => $stock->quantity,
                    'actual_quantity_added' => $add,
                    'checked_at' => now(),
                    'checked_by' => $user->id,
                    'exception_reason' => $lines[$item->id]['exception_reason'],
                ]);
            }

            $locked->update([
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

    /** Fetch a travel estimate only after the worker requests it. */
    public function travelTime(Request $request, Replenishment $replenishment, GoogleRoutesService $routes)
    {
        $this->authorizeStop($replenishment, $request->user());
        $data = $request->validate([
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'origin_address' => ['nullable', 'string', 'max:255'],
        ]);
        if (empty($data['origin_address']) && (! isset($data['latitude']) || ! isset($data['longitude']))) {
            throw ValidationException::withMessages(['origin_address' => 'Allow location or enter a starting address.']);
        }

        try {
            return response()->json($routes->estimate(
                isset($data['latitude']) ? (float) $data['latitude'] : null,
                isset($data['longitude']) ? (float) $data['longitude'] : null,
                $data['origin_address'] ?? null,
                $replenishment->machine
            ));
        } catch (Throwable $exception) {
            // The external response can contain internal details. Keep the UI message generic.
            return response()->json(['message' => 'Travel time is unavailable. Use Navigate to open Google Maps.'], 503);
        }
    }

    private function authorizeStop(Replenishment $task, User $user): void
    {
        abort_unless($user->isManager() || ($user->role === 'replenisher' && (int) $task->assigned_to === (int) $user->id), 403);
    }

    /** Require an explicit decision for each line; never fall back to the suggested amount. */
    private function validatedLines(Request $request, Replenishment $task, bool $complete): array
    {
        $posted = $request->validate(['items' => ['required', 'array']])['items'];
        $expected = $task->items->pluck('id')->map(fn ($id) => (string) $id)->sort()->values()->all();
        $actual = collect(array_keys($posted))->map(fn ($id) => (string) $id)->sort()->values()->all();
        if ($expected !== $actual || $expected === []) {
            throw ValidationException::withMessages(['items' => 'The checklist has changed. Refresh the stop and review every item.']);
        }

        $lines = [];
        foreach ($task->items as $item) {
            $raw = $posted[$item->id];
            // Scalar input preserves the old direct-completion form for existing clients.
            $line = is_array($raw) ? $raw : ['quantity' => $raw, 'checked' => 1];
            $line = Validator::make($line, [
                'quantity' => [$complete ? 'required' : 'nullable', 'integer', 'min:0'],
                'checked' => ['sometimes', 'boolean'],
                'exception_reason' => ['nullable', 'string', 'max:255'],
            ])->validate();
            $checked = (bool) ($line['checked'] ?? false);
            $quantity = isset($line['quantity']) ? (int) $line['quantity'] : null;
            $reason = trim((string) ($line['exception_reason'] ?? ''));
            if (($complete && ! $checked) || ($checked && $quantity === null)) {
                throw ValidationException::withMessages(['items.'.$item->id => 'Confirm this item and enter its actual quantity.']);
            }
            if ($checked && $quantity === 0 && $reason === '') {
                throw ValidationException::withMessages(['items.'.$item->id => 'Explain why no units were loaded.']);
            }
            $lines[$item->id] = ['quantity' => $quantity, 'checked' => $checked, 'exception_reason' => $reason ?: null];
        }

        return $lines;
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
