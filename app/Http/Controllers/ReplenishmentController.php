<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\MachineProductStock;
use App\Models\Replenishment;
use App\Models\User;
use App\Models\VendingMachine;
use App\Services\LowStockAlertService;
use App\Services\GoogleRoutesService;
use App\Services\MachineStockService;
use App\Services\ReplenishmentPlanningService;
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
    private const DATE_SQL = 'COALESCE(replenishments.completed_at, replenishments.cancelled_at, replenishments.created_at)';

    public function index(Request $request)
    {
        $pendingTasks = Replenishment::with(['machine', 'assignee', 'items.product'])->withCount('items')
            ->where('status', 'pending');
        if ($request->filled('active_q')) {
            $term = '%'.trim((string) $request->query('active_q')).'%';
            $pendingTasks->where(fn ($q) => $q->where('reference', 'like', $term)
                ->orWhereHas('machine', fn ($m) => $m->where('code', 'like', $term)->orWhere('name', 'like', $term)->orWhere('location', 'like', $term))
                ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', $term))
                ->orWhereHas('assignee', fn ($u) => $u->where('name', 'like', $term)));
        }
        if ($request->filled('active_stage')) {
            match ($request->query('active_stage')) {
                'review' => $pendingTasks->where('needs_review', true),
                'unassigned' => $pendingTasks->whereNull('assigned_to'),
                'assigned' => $pendingTasks->whereNotNull('assigned_to'),
                default => null,
            };
        }
        $pendingTasks = $pendingTasks->oldest()->get();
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
            'review' => Replenishment::where('status', 'pending')->where('needs_review', true)->count(),
        ];

        $machines = VendingMachine::orderBy('name')->get();
        $replenishers = $this->fieldStaff();

        return view('replenishments.index', compact('pendingTasks', 'records', 'stats', 'machines', 'replenishers'));
    }

    /** A manual repair action shares the exact planner used by automatic updates. */
    public function generate(LowStockAlertService $service, ReplenishmentPlanningService $planner)
    {
        $service->sync();
        $counts = $planner->planAll();
        return redirect()->route('replenishments.index')->with('success',
            "Plan scan finished: {$counts['created']} created, {$counts['updated']} extended, {$counts['review']} need review.");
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

    /** Dispatch edits planned units; this never changes stock or a completion receipt. */
    public function editPlan(Replenishment $replenishment)
    {
        abort_unless($replenishment->status === 'pending', 422, 'Only pending plans can be edited.');
        $replenishment->load(['machine', 'items.product']);
        $stocks = MachineProductStock::with('product')->where('vending_machine_id', $replenishment->vending_machine_id)
            ->orderBy('product_id')->get();
        $openAlerts = LowStockAlert::where('vending_machine_id', $replenishment->vending_machine_id)
            ->whereIn('status', ['active', 'acknowledged'])->get()->keyBy('product_id');
        $events = DB::table('replenishment_plan_events')->where('replenishment_id', $replenishment->id)
            ->orderByDesc('id')->limit(12)->get();
        return view('replenishments.plan', compact('replenishment', 'stocks', 'openAlerts', 'events'));
    }

    public function updatePlan(Request $request, Replenishment $replenishment, ReplenishmentPlanningService $planner)
    {
        $data = $request->validate([
            'plan_version' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
            'items.*.reason' => ['nullable', 'string', 'max:255'],
            'reset_progress' => ['sometimes', 'accepted'],
        ]);
        $notifyId = DB::transaction(function () use ($request, $replenishment, $planner, $data) {
            $machine = VendingMachine::whereKey($replenishment->vending_machine_id)->lockForUpdate()->firstOrFail();
            abort_unless($machine->is_active, 422, 'This machine is inactive.');
            $task = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            abort_unless($task->status === 'pending', 422, 'This task is no longer pending.');
            if ((int) $task->plan_version !== (int) $data['plan_version']) {
                throw ValidationException::withMessages(['plan_version' => 'This plan changed. Refresh and review it before saving.']);
            }
            $stocks = MachineProductStock::where('vending_machine_id', $machine->id)->orderBy('id')->lockForUpdate()->get();
            $expected = $stocks->pluck('id')->map(fn ($id) => (string) $id)->sort()->values()->all();
            $posted = collect(array_keys($data['items']))->map(fn ($id) => (string) $id)->sort()->values()->all();
            if ($expected !== $posted) {
                throw ValidationException::withMessages(['items' => 'Machine stock changed. Refresh the plan before saving.']);
            }
            $task->load('items');
            $openAlerts = LowStockAlert::where('vending_machine_id', $machine->id)
                ->whereIn('status', ['active', 'acknowledged'])->get()->keyBy('product_id');
            $hasProgress = $task->items->contains(fn ($item) => $item->checked_at || $item->actual_quantity_added !== null);
            if ($hasProgress && empty($data['reset_progress'])) {
                throw ValidationException::withMessages(['reset_progress' => 'The worker has saved progress. Confirm the checklist reset before editing.']);
            }
            $details = [];
            $positive = 0;
            foreach ($stocks as $stock) {
                $line = $data['items'][$stock->id];
                $quantity = (int) $line['quantity'];
                $reason = trim((string) ($line['reason'] ?? ''));
                if ($quantity > max(0, (int) $stock->capacity - (int) $stock->quantity)) {
                    throw ValidationException::withMessages(['items.'.$stock->id.'.quantity' => 'Planned units exceed current free capacity.']);
                }
                $item = $task->items->firstWhere('product_id', $stock->product_id);
                $newAlert = $openAlerts->get($stock->product_id);
                if (! $item && $newAlert && $quantity === 0 && $reason === '') {
                    throw ValidationException::withMessages(['items.'.$stock->id.'.reason' => 'Explain why this new low-stock alert is excluded.']);
                }
                if ($item && $quantity === 0 && $reason === '') {
                    throw ValidationException::withMessages(['items.'.$stock->id.'.reason' => 'Explain why this item is excluded from the load.']);
                }
                if (! $item && $quantity === 0 && ! $newAlert) continue;
                $positive += $quantity;
                $details[] = ['product_id' => $stock->product_id, 'before' => $item?->planned_quantity, 'planned' => $quantity];
            }
            if ($positive === 0) throw ValidationException::withMessages(['items' => 'Plan at least one unit before saving.']);
            foreach ($stocks as $stock) {
                $line = $data['items'][$stock->id];
                $quantity = (int) $line['quantity'];
                $item = $task->items->firstWhere('product_id', $stock->product_id);
                $newAlert = $openAlerts->get($stock->product_id);
                if (! $item && $quantity === 0 && ! $newAlert) continue;
                $attributes = [
                    'machine_product_stock_id' => $stock->id,
                    'low_stock_alert_id' => $newAlert?->id ?? $item?->low_stock_alert_id,
                    'planned_quantity' => $quantity,
                    'suggested_quantity' => max(0, $stock->capacity - $stock->quantity),
                    'planning_note' => trim((string) ($line['reason'] ?? '')) ?: null,
                    'quantity_before' => $stock->quantity,
                    'quantity_added' => $quantity,
                    'quantity_after' => $stock->quantity + $quantity,
                ];
                if ($item) $item->update($attributes + ($hasProgress ? [
                    'actual_quantity_added' => null, 'checked_at' => null, 'checked_by' => null, 'exception_reason' => null,
                ] : []));
                else $task->items()->create($attributes + [
                    'product_id' => $stock->product_id, 'suggested_quantity' => max(0, $stock->capacity - $stock->quantity),
                    'low_stock_alert_id' => $newAlert?->id,
                ]);
            }
            // A removed slot cannot appear on the worker checklist. The event keeps the decision visible.
            $stockProducts = $stocks->pluck('product_id')->all();
            foreach ($task->items as $item) {
                if (! in_array($item->product_id, $stockProducts, true)) {
                    $details[] = ['product_id' => $item->product_id, 'removed' => 'stock row removed'];
                    $item->delete();
                }
            }
            $task->update(['plan_version' => $task->plan_version + 1, 'plan_edited_by' => $request->user()->id,
                'planned_at' => now(), 'needs_review' => false]);
            $planner->event($task, $hasProgress ? 'edited_reset_progress' : 'edited', $request->user()->id, ['lines' => $details]);
            return $hasProgress ? $task->assigned_to : null;
        });
        if ($notifyId) $this->notifyWorker($notifyId, $replenishment, 'The restock plan changed and your saved checklist was reset.');
        return redirect()->route('replenishments.show', $replenishment)->with('success', 'Plan saved. Machine stock was not changed.');
    }

    public function assign(Request $request, Replenishment $replenishment, ReplenishmentPlanningService $planner)
    {
        $data = $request->validate([
            'assigned_to' => ['required', Rule::exists('users', 'id')->whereIn('role', User::FIELD_ROLES)],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
            'reset_progress' => ['sometimes', 'accepted'],
        ]);

        $previous = DB::transaction(function () use ($replenishment, $data, $request, $planner) {
            $machine = VendingMachine::whereKey($replenishment->vending_machine_id)->lockForUpdate()->firstOrFail();
            abort_unless($machine->is_active, 422, 'This machine is inactive.');
            $task = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            abort_unless($task->status === 'pending', 422, 'Only pending tasks can be assigned.');
            abort_unless($task->machine()->where('is_active', true)->exists(), 422, 'This machine is inactive.');
            abort_unless(! $task->needs_review, 422, 'Review and save this plan before assigning it.');
            foreach ($task->items as $item) {
                $stock = MachineProductStock::where('vending_machine_id', $machine->id)
                    ->where('product_id', $item->product_id)->first();
                if (! $stock || (int) $item->quantity_before !== (int) $stock->quantity
                    || (int) ($item->planned_quantity ?? $item->quantity_added) > max(0, $stock->capacity - $stock->quantity)) {
                    throw ValidationException::withMessages(['items' => 'Machine stock changed. Review and save the plan before assigning it.']);
                }
            }

            // A new worker must not inherit another person's unfinished checklist.
            $changingWorker = $task->assigned_to !== null && (int) $task->assigned_to !== (int) $data['assigned_to'];
            $hasProgress = $changingWorker && $task->items()->where(function ($q) {
                $q->whereNotNull('checked_at')->orWhereNotNull('actual_quantity_added');
            })->exists();
            if ($hasProgress && empty($data['reset_progress'])) {
                throw ValidationException::withMessages(['reset_progress' => 'The previous worker has saved progress. Confirm its reset to reassign.']);
            }
            $oldWorker = $task->assigned_to;
            if ($changingWorker) {
                $task->items()->update(['actual_quantity_added' => null, 'checked_at' => null, 'checked_by' => null, 'exception_reason' => null]);
            }
            $task->update([
                'assigned_to' => $data['assigned_to'],
                'assigned_at' => now(),
                'service_date' => $data['service_date'] ?? now('Asia/Dhaka')->toDateString(),
            ]);
            $planner->event($task, $changingWorker ? 'reassigned' : 'assigned', $request->user()->id,
                ['from' => $oldWorker, 'to' => (int) $data['assigned_to'], 'reset_progress' => $hasProgress]);
            return $changingWorker ? $oldWorker : null;
        });

        if ($previous) $this->notifyWorker($previous, $replenishment, 'Your restock stop was reassigned to another worker.');
        $this->notifyWorker((int) $data['assigned_to'], $replenishment, 'A restock stop was assigned or updated for you.');

        return back()->with('success', 'Replenishment task assigned.');
    }

    public function cancel(Request $request, Replenishment $replenishment, ReplenishmentPlanningService $planner)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $workerId = DB::transaction(function () use ($request, $replenishment, $planner, $data) {
            VendingMachine::whereKey($replenishment->vending_machine_id)->lockForUpdate()->firstOrFail();
            $task = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            abort_unless($task->status === 'pending', 422, 'Only pending tasks can be cancelled.');
            $task->update(['status' => 'cancelled', 'open_machine_key' => null,
                'cancelled_at' => now(), 'cancelled_by' => $request->user()->id,
                'cancellation_reason' => $data['reason']]);
            $planner->event($task, 'cancelled', $request->user()->id, ['reason' => $data['reason']]);
            return $task->assigned_to;
        });
        if ($workerId) $this->notifyWorker($workerId, $replenishment, 'This restock stop was cancelled.');
        return redirect()->route('replenishments.index')->with('success', 'Task cancelled. Use Retry if the current low-stock incident still needs service.');
    }

    public function retry(Request $request, Replenishment $replenishment, ReplenishmentPlanningService $planner)
    {
        abort_unless(in_array($replenishment->status, ['completed', 'cancelled'], true), 422, 'Close the current task before retrying.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $task = $planner->retry($replenishment, $request->user()->id, $data['reason']);
        return redirect()->route('replenishments.show', $task)->with('success', 'A new unassigned plan was created for current low-stock items.');
    }

    /** Save a partial checklist without changing the machine's stock. */
    public function saveProgress(Request $request, Replenishment $replenishment)
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $replenishment, $user) {
            $machine = VendingMachine::whereKey($replenishment->vending_machine_id)->lockForUpdate()->firstOrFail();
            abort_unless($machine->is_active, 422, 'This machine is inactive.');
            $task = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeWorker($task, $user);
            abort_unless($task->status === 'pending' && $task->machine()->where('is_active', true)->exists(), 422, 'This stop is no longer active.');
            abort_unless($task->assigned_to !== null, 422, 'Assign this stop to a replenisher before recording progress.');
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

    public function complete(Request $request, Replenishment $replenishment, LowStockAlertService $service, MachineStockService $stockEntries)
    {
        abort_unless($replenishment->status === 'pending', 422, 'This task is already completed.');
        abort_unless($replenishment->assigned_to !== null, 422, 'Assign this stop to a replenisher before completing it.');
        $user = $request->user();
        $this->authorizeWorker($replenishment, $user);

        $data = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $replenishment, $data, $user, $service, $stockEntries) {
            $machine = VendingMachine::whereKey($replenishment->vending_machine_id)->lockForUpdate()->firstOrFail();
            abort_unless($machine->is_active, 422, 'This machine is inactive.');
            // Lock the task itself so two simultaneous submissions cannot both add stock.
            $locked = Replenishment::whereKey($replenishment->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending' && $locked->machine()->where('is_active', true)->exists(), 422, 'This stop is no longer active.');
            abort_unless($locked->assigned_to !== null, 422, 'Assign this stop to a replenisher before completing it.');
            $this->authorizeWorker($locked, $user);
            $locked->load('items');
            $lines = $this->validatedLines($request, $locked, true);
            $batchId = (string) Str::uuid();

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
                $stockEntries->record($stock, $before, (int) $stock->quantity, 'replenishment', $batchId,
                    'Completed restock '.$locked->reference, $user->id, null, $locked->id);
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
                'open_machine_key' => null,
                'completed_by' => $user->id,
                'completed_at' => now(),
                'duration_minutes' => $data['duration_minutes'],
                'notes' => $data['notes'] ?? null,
            ]);
            $service->sync($locked->vending_machine_id);
            app(ReplenishmentPlanningService::class)->event($locked, 'completed', $user->id);
        });

        return redirect()->route('replenishments.show', $replenishment)->with('success', 'Replenishment completed and stock updated.');
    }

    /** Fetch a travel estimate only after the worker requests it. */
    public function travelTime(Request $request, Replenishment $replenishment, GoogleRoutesService $routes)
    {
        $this->authorizeStop($replenishment, $request->user());
        abort_unless($replenishment->status === 'pending' && $replenishment->machine()->where('is_active', true)->exists(), 422, 'This stop is no longer active.');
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

    /** Only the assigned field worker may record what physically happened at a stop. */
    private function authorizeWorker(Replenishment $task, User $user): void
    {
        abort_unless($user->role === 'replenisher' && (int) $task->assigned_to === (int) $user->id, 403);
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

        if (in_array($request->query('status'), ['pending', 'completed', 'cancelled'], true)) {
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

    private function notifyWorker(int $workerId, Replenishment $task, string $message): void
    {
        try {
            User::find($workerId)?->notify(new \App\Notifications\ReplenishmentPlanNotification($task, $message));
        } catch (\Throwable $exception) {
            // A notification outage cannot undo a committed dispatch decision.
            report($exception);
        }
    }

}
