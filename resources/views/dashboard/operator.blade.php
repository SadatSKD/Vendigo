@extends('layouts.app')
@section('title', 'Operations Today')
@section('breadcrumb', 'TODAY')
@section('content')
<x-v.page-header eyebrow="Operator · Control room" title="Operations Today" subtitle="Find the next machine issue, assign work, and track the queue.">
    <x-slot:actions><form method="POST" action="{{ route('replenishments.generate') }}">@csrf<button class="btn btn-lime">Generate restock tasks</button></form></x-slot:actions>
</x-v.page-header>

<x-v.stats>
    <x-v.stat label="Offline" :value="$counts['offline']" tone="text-sky-400" />
    <x-v.stat label="Out of stock" :value="$counts['out_of_stock']" tone="text-brand-red" />
    <x-v.stat label="Needs restocking" :value="$counts['needs_restocking']" tone="text-brand-orange" />
    <x-v.stat label="Pending tasks" :value="$pendingCount" tone="text-brand-pink" />
</x-v.stats>

<div class="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(18rem,1fr)]">
    <section>
        <x-v.section title="Needs action" subtitle="Offline first, then empty and low-stock machines. Checked {{ $checkedAt->format('H:i T') }}">
            <x-slot:actions><a class="text-link" href="{{ route('fleet.index') }}">Full Fleet Status →</a></x-slot:actions>
        </x-v.section>

        <form method="GET" action="{{ route('dashboard') }}" class="mb-3 flex flex-col gap-2 sm:flex-row">
            <label class="sr-only" for="queue-search">Search machine code, name or location</label>
            <input id="queue-search" class="field flex-1" name="q" value="{{ $search }}" placeholder="Search machine code, name or location">
            <button class="btn btn-lime">Search</button>
            @if($search !== '')<a class="btn btn-dark" href="{{ route('dashboard') }}">Clear</a>@endif
        </form>

        <div class="panel divide-y divide-ink-500">
            @forelse($urgent as $machine)
                <a class="flex flex-col gap-3 p-4 hover:bg-ink-500 sm:flex-row sm:items-center sm:justify-between" href="{{ route('machines.show', $machine) }}">
                    <span class="min-w-0"><strong class="block text-sm text-white">{{ $machine->code }} · {{ $machine->name }}</strong><small class="block truncate text-zinc-400">{{ $machine->location }}</small><small class="block text-zinc-500">{{ $machine->out_count }} empty · {{ $machine->low_count }} low · last report {{ $machine->last_reported_at?->diffForHumans() ?? 'never' }}</small></span>
                    <span class="flex items-center gap-3"><x-v.pill :tone="$machine->status === 'offline' ? 'info' : ($machine->status === 'out_of_stock' ? 'danger' : 'warning')">{{ \App\Services\FleetSnapshotService::LABELS[$machine->status] }}</x-v.pill><span class="text-xs font-bold text-brand-lime">Inspect →</span></span>
                </a>
            @empty
                <p class="p-6 text-sm text-zinc-400">{{ $search !== '' ? 'No machine issues match your search.' : 'All clear. No active machines need attention right now.' }} <a class="text-link" href="{{ route('fleet.index') }}">View fleet</a></p>
            @endforelse
        </div>
    </section>

    <section>
        <x-v.section title="Item stock alerts" subtitle="New alerts first, then acknowledged items">
            <x-slot:actions><a class="text-link" href="{{ route('low-stock.index') }}">All alerts →</a></x-slot:actions>
        </x-v.section>
        <div class="panel mb-5 divide-y divide-ink-500">
            @forelse($itemAlerts as $alert)
                <a class="flex items-center justify-between gap-3 p-4 hover:bg-ink-500" href="{{ route('low-stock.index', ['machine' => $alert->vending_machine_id]) }}">
                    <span class="min-w-0"><strong class="block truncate text-sm text-white">{{ $alert->machine->code }} · {{ $alert->product->name }}</strong><small class="block text-zinc-400">{{ $alert->current_quantity ?? $alert->quantity_at_trigger }} remaining / threshold {{ $alert->current_threshold ?? $alert->threshold_at_trigger }} · {{ $alert->triggered_at?->diffForHumans() }}</small></span>
                    <x-v.pill :tone="$alert->status === 'acknowledged' ? 'info' : ($alert->severity === 'out_of_stock' ? 'danger' : 'warning')">{{ $alert->status === 'acknowledged' ? 'Seen' : ($alert->severity === 'out_of_stock' ? 'Empty' : 'Low') }}</x-v.pill>
                </a>
            @empty
                <p class="p-5 text-sm text-zinc-400">No new item stock alerts need attention.</p>
            @endforelse
        </div>
        <x-v.section title="Unassigned stops" subtitle="Pending restocks awaiting a field worker">
            <x-slot:actions><a class="text-link" href="{{ route('replenishments.index', ['status' => 'pending']) }}">Dispatch board →</a></x-slot:actions>
        </x-v.section>
        <div class="panel divide-y divide-ink-500">
            @forelse($unassignedTasks as $task)
                <a class="block p-4 hover:bg-ink-500" href="{{ route('replenishments.show', $task) }}"><strong class="block text-sm text-white">{{ $task->machine->code }} · {{ $task->machine->name }}</strong><small class="block text-zinc-400">{{ $task->reference }} · {{ $task->items->count() }} items · created {{ $task->created_at->diffForHumans() }}</small><span class="text-xs font-bold text-brand-lime">Assign worker →</span></a>
            @empty
                <p class="p-6 text-sm text-zinc-400">No unassigned restock tasks. Generate tasks from active stock alerts when needed.</p>
            @endforelse
        </div>
        <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-1">
            <a class="panel block p-4 hover:bg-ink-500" href="{{ route('low-stock.index') }}"><strong class="block text-sm text-white">Stock & Alerts</strong><span class="text-xs text-zinc-400">Review empty and low machine items →</span></a>
            <a class="panel block p-4 hover:bg-ink-500" href="{{ route('machines.index') }}"><strong class="block text-sm text-white">Machine directory</strong><span class="text-xs text-zinc-400">Find a location or inspect slots →</span></a>
        </div>
    </section>
</div>
@endsection
