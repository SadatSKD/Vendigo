<?php

namespace App\Http\Controllers;

use App\Models\LowStockAlert;
use App\Models\MachinePlacementApplication;
use App\Models\Replenishment;
use App\Models\User;
use App\Services\FleetSnapshotService;
use App\Services\MachineStatusService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, FleetSnapshotService $fleet)
    {
        $role = $request->user()->role;

        if ($role === 'site_host') {
            return redirect()->route('applications.index');
        }

        // Existing purchase accounts stay separate until an administrator migrates them.
        if ($role === 'user') {
            return view('dashboard.legacy');
        }

        abort_unless(in_array($role, ['admin', 'operator', 'replenisher'], true), 403);

        if ($role === 'replenisher') {
            return $this->fieldToday($request);
        }

        $snapshot = $fleet->current();
        $machines = $snapshot['machines'];
        $counts = $snapshot['counts'];
        $checkedAt = $snapshot['checkedAt'];
        $urgent = $machines->filter(fn ($machine) => $machine->status !== MachineStatusService::NORMAL)
            ->sortBy(fn ($machine) => array_search($machine->status, [
                MachineStatusService::OFFLINE,
                MachineStatusService::OUT_OF_STOCK,
                MachineStatusService::NEEDS_RESTOCKING,
            ], true))->values();

        if ($role === 'admin') {
            // Only submitted applications need a first review. Later active stages stay in the full queue.
            $newRequestCount = MachinePlacementApplication::where('status', 'submitted')->count();
            $newRequests = MachinePlacementApplication::with('applicant')->where('status', 'submitted')
                ->orderBy('submitted_at')->take(5)->get();
            $openRequestCount = MachinePlacementApplication::whereIn('status', MachinePlacementApplication::OPEN_STATUSES)->count();
            $openAlerts = LowStockAlert::with(['machine', 'product'])->whereIn('status', ['active', 'acknowledged'])
                ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
                ->orderByRaw("CASE severity WHEN 'out_of_stock' THEN 0 ELSE 1 END")
                ->latest('triggered_at')->take(5)->get();
            $unassigned = Replenishment::where('status', 'pending')->whereNull('assigned_to')->count();
            $pending = Replenishment::where('status', 'pending')->count();
            $completedToday = Replenishment::where('status', 'completed')->whereDate('completed_at', today())->count();
            $staffCount = User::whereIn('role', ['operator', 'replenisher'])->count();

            return view('dashboard.admin', compact('machines', 'counts', 'checkedAt', 'urgent', 'openAlerts', 'unassigned', 'pending', 'completedToday', 'staffCount', 'newRequestCount', 'newRequests', 'openRequestCount'));
        }

        // Search is limited to the action queue and keeps a shareable URL.
        $search = $this->searchTerm($request, 'q');
        if ($search !== '') {
            $urgent = $urgent->filter(fn ($machine) => str_contains(mb_strtolower($machine->code.' '.$machine->name.' '.$machine->location), mb_strtolower($search)))->values();
        }
        $unassignedTasks = Replenishment::with(['machine', 'items'])->where('status', 'pending')
            ->whereNull('assigned_to')->oldest()->take(5)->get();
        $pendingCount = Replenishment::where('status', 'pending')->count();
        $itemAlerts = LowStockAlert::with(['machine', 'product'])->whereIn('status', ['active', 'acknowledged'])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE severity WHEN 'out_of_stock' THEN 0 ELSE 1 END")
            ->oldest('triggered_at')->take(5)->get();

        return view('dashboard.operator', compact('machines', 'counts', 'checkedAt', 'urgent', 'search', 'unassignedTasks', 'pendingCount', 'itemAlerts'));
    }

    public function fleet(Request $request, FleetSnapshotService $fleet)
    {
        $snapshot = $fleet->current();
        $allMachines = $snapshot['machines'];
        $statusCounts = $snapshot['counts'];
        $checkedAt = $snapshot['checkedAt'];
        $offlineAfterHours = $snapshot['offlineAfterHours'];
        $statuses = FleetSnapshotService::LABELS;
        $machineCount = $allMachines->count();
        $statusFilter = in_array($request->query('status'), array_keys($statuses), true) ? $request->query('status') : 'all';
        $search = $this->searchTerm($request, 'q');
        $location = $this->searchTerm($request, 'location');
        $age = in_array($request->query('age'), ['1', '2', '6', '24'], true) ? (int) $request->query('age') : null;

        $machines = $allMachines->filter(function ($machine) use ($statusFilter, $search, $location, $age, $checkedAt) {
            if ($statusFilter !== 'all' && $machine->status !== $statusFilter) return false;
            if ($search !== '' && ! str_contains(mb_strtolower($machine->code.' '.$machine->name.' '.$machine->location), mb_strtolower($search))) return false;
            if ($location !== '' && ! str_contains(mb_strtolower($machine->location), mb_strtolower($location))) return false;
            if ($age !== null && $machine->last_reported_at?->greaterThan($checkedAt->copy()->subHours($age))) return false;
            return true;
        })->values();

        return view('dashboard', compact('machineCount', 'machines', 'statuses', 'statusCounts', 'statusFilter', 'offlineAfterHours', 'checkedAt', 'search', 'location', 'age'));
    }

    public function stops(Request $request)
    {
        abort_unless($request->user()->role === 'replenisher', 403);

        return $this->fieldToday($request, true);
    }

    private function fieldToday(Request $request, bool $routeView = false)
    {
        $today = now('Asia/Dhaka')->toDateString();
        $dayStart = now('Asia/Dhaka')->startOfDay()->utc();
        $dayEnd = now('Asia/Dhaka')->endOfDay()->utc();
        $query = Replenishment::with(['machine', 'items.product'])
            ->where('assigned_to', $request->user()->id)
            ->whereIn('status', ['pending', 'completed']);
        $search = $this->searchTerm($request, 'q');
        if ($search !== '') {
            $query->whereHas('machine', fn ($machine) => $machine
                ->where('code', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')
                ->orWhere('location', 'like', '%'.$search.'%'));
        }
        $tab = in_array($request->query('tab'), ['today', 'overdue', 'upcoming', 'completed', 'all'], true)
            ? $request->query('tab') : ($request->query('status') === 'completed' ? 'completed' : 'today');
        // Existing undated assignments stay visible in Today until dispatch dates them.
        if ($tab === 'today') $query->where(fn ($q) => $q
            ->where(fn ($pending) => $pending->where('status', 'pending')
                ->where(fn ($due) => $due->whereDate('service_date', $today)->orWhereNull('service_date')))
            ->orWhere(fn ($completed) => $completed->where('status', 'completed')
                ->whereBetween('completed_at', [$dayStart, $dayEnd])));
        if ($tab === 'overdue') $query->where('status', 'pending')->whereDate('service_date', '<', $today);
        if ($tab === 'upcoming') $query->where('status', 'pending')->whereDate('service_date', '>', $today);
        if ($tab === 'completed') $query->where('status', 'completed');

        // Keep old status URLs usable while the new tab links are adopted.
        $status = in_array($request->query('status'), ['pending', 'completed'], true) ? $request->query('status') : 'all';
        if ($status !== 'all') $query->where('status', $status);

        $stops = $query->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
            ->orderBy('assigned_at')->orderBy('id')->get();
        $myPending = Replenishment::where('assigned_to', $request->user()->id)->where('status', 'pending');
        $pendingCount = (clone $myPending)->where(fn ($q) => $q->whereDate('service_date', $today)->orWhereNull('service_date'))->count();
        $overdueCount = (clone $myPending)->whereDate('service_date', '<', $today)->count();
        $upcomingCount = (clone $myPending)->whereDate('service_date', '>', $today)->count();
        $completedCount = Replenishment::where('assigned_to', $request->user()->id)->where('status', 'completed')->whereBetween('completed_at', [$dayStart, $dayEnd])->count();
        $unassignedCount = Replenishment::where('status', 'pending')->whereNull('assigned_to')->count();

        return view('dashboard.replenisher', compact('stops', 'pendingCount', 'overdueCount', 'upcomingCount', 'completedCount', 'unassignedCount', 'search', 'status', 'tab', 'routeView'));
    }

    private function searchTerm(Request $request, string $key): string
    {
        $value = $request->query($key);
        return is_string($value) ? mb_substr(trim($value), 0, 120) : '';
    }
}
