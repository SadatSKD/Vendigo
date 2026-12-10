@extends('layouts.app')
@section('title', 'Owner Overview')
@section('breadcrumb', 'OVERVIEW')
@section('content')
<x-v.page-header eyebrow="Administrator · Business overview" title="Owner Overview" subtitle="Fleet health and operational decisions at a glance.">
    <x-slot:actions><a class="btn btn-lime" href="{{ route('machines.create') }}">+ Add machine</a></x-slot:actions>
</x-v.page-header>

<x-v.stats>
    <x-v.stat label="Active machines" :value="$machines->count()" />
    <x-v.stat label="Offline" :value="$counts['offline']" tone="text-sky-400" />
    <x-v.stat label="Out of stock" :value="$counts['out_of_stock']" tone="text-brand-red" />
    <x-v.stat label="Pending machine requests" :value="$newRequestCount" tone="text-brand-orange" />
</x-v.stats>

<div class="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(18rem,1fr)]">
    <section>
        <x-v.section title="Pending machine requests" subtitle="Submitted sites waiting for their first review">
            <x-slot:actions><a class="text-link" href="{{ route('placement.index', ['status' => 'submitted']) }}">Review requests →</a></x-slot:actions>
        </x-v.section>
        <div class="panel mb-5 divide-y divide-ink-500">
            @forelse($newRequests as $application)
                <a class="flex items-center justify-between gap-4 p-4 hover:bg-ink-500" href="{{ route('placement.show', $application) }}">
                    <span class="min-w-0"><strong class="block truncate text-sm text-white">{{ $application->reference }} · {{ $application->venue_name }}</strong><small class="block truncate text-zinc-400">{{ $application->applicant?->name ?? 'Former account' }} · {{ $application->city }} · Submitted {{ $application->submitted_at?->diffForHumans() ?? 'recently' }}</small></span>
                    <x-v.pill tone="warning">New</x-v.pill>
                </a>
            @empty
                <p class="p-5 text-sm text-zinc-400">No new machine requests are waiting for review. <a class="text-link" href="{{ route('placement.index') }}">View all placement requests →</a></p>
            @endforelse
        </div>

        <x-v.section title="Needs your attention" subtitle="Most urgent machine and stock issues">
            <x-slot:actions><a class="text-link" href="{{ route('fleet.index') }}">Open Fleet Status →</a></x-slot:actions>
        </x-v.section>
        <div class="panel divide-y divide-ink-500">
            @forelse($urgent->take(5) as $machine)
                <a class="flex items-center justify-between gap-4 p-4 hover:bg-ink-500" href="{{ route('machines.show', $machine) }}">
                    <span class="min-w-0"><strong class="block text-sm text-white">{{ $machine->code }} · {{ $machine->name }}</strong><small class="block truncate text-zinc-500">{{ $machine->location }} · Last report {{ $machine->last_reported_at?->diffForHumans() ?? 'never' }}</small></span>
                    <x-v.pill :tone="$machine->status === 'offline' ? 'info' : ($machine->status === 'out_of_stock' ? 'danger' : 'warning')">{{ \App\Services\FleetSnapshotService::LABELS[$machine->status] }}</x-v.pill>
                </a>
            @empty
                <p class="p-6 text-sm text-zinc-400">All active machines are reporting and stocked above their thresholds.</p>
            @endforelse
        </div>

        <x-v.section title="Open stock alerts" subtitle="New alerts first, then acknowledged items">
            <x-slot:actions><a class="text-link" href="{{ route('low-stock.index') }}">View all alerts →</a></x-slot:actions>
        </x-v.section>
        <div class="panel divide-y divide-ink-500">
            @forelse($openAlerts as $alert)
                <a class="flex items-center justify-between gap-3 p-4 hover:bg-ink-500" href="{{ route('low-stock.index', ['machine' => $alert->vending_machine_id]) }}">
                    <span><strong class="block text-sm text-white">{{ $alert->machine->code }} · {{ $alert->product->name }}</strong><small class="text-zinc-500">{{ $alert->current_quantity ?? $alert->quantity_at_trigger }} remaining / threshold {{ $alert->current_threshold ?? $alert->threshold_at_trigger }} · triggered {{ $alert->triggered_at?->diffForHumans() }}</small></span>
                    <x-v.pill :tone="$alert->status === 'acknowledged' ? 'info' : ($alert->severity === 'out_of_stock' ? 'danger' : 'warning')">{{ $alert->status === 'acknowledged' ? 'Seen' : ($alert->severity === 'out_of_stock' ? 'Empty' : 'Low') }}</x-v.pill>
                </a>
            @empty
                <p class="p-6 text-sm text-zinc-400">No open stock alerts.</p>
            @endforelse
        </div>
    </section>

    <section>
        <x-v.section title="Fleet health" subtitle="Checked {{ $checkedAt->format('H:i T') }}">
            <x-slot:actions><a class="text-link" href="{{ route('fleet.index') }}">Full fleet →</a></x-slot:actions>
        </x-v.section>
        <div class="panel grid gap-3 p-5">
            @foreach(\App\Services\FleetSnapshotService::LABELS as $status => $label)
                <a class="flex items-center justify-between rounded-xl border border-ink-500 p-3 hover:bg-ink-500" href="{{ route('fleet.index', ['status' => $status]) }}"><span class="text-sm text-zinc-300">{{ $label }}</span><strong class="text-lg text-white">{{ $counts[$status] }}</strong></a>
            @endforeach
        </div>

        <x-v.section title="Operations" subtitle="Current task workload" />
        <div class="panel grid gap-3 p-5 text-sm text-zinc-300">
            <p class="flex justify-between"><span>Open placement requests</span><strong class="text-white">{{ $openRequestCount }}</strong></p>
            <p class="flex justify-between"><span>Pending replenishments</span><strong class="text-white">{{ $pending }}</strong></p>
            <p class="flex justify-between"><span>Unassigned replenishments</span><strong class="text-white">{{ $unassigned }}</strong></p>
            <p class="flex justify-between"><span>Completed today</span><strong class="text-white">{{ $completedToday }}</strong></p>
            <p class="flex justify-between"><span>Operators and replenishers</span><strong class="text-white">{{ $staffCount }}</strong></p>
            <a class="text-link mt-2" href="{{ route('replenishments.index', ['status' => 'pending']) }}">Review tasks →</a>
        </div>

        <x-v.section title="Sales snapshot" subtitle="Machine-linked sales only" />
        <div class="panel p-5 text-sm text-zinc-400">No machine sales recorded yet. Legacy product purchases are kept separately and are not counted as vending revenue.</div>
    </section>
</div>
@endsection
