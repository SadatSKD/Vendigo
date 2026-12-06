@extends('layouts.app')
@section('title', 'Fleet Status')
@section('breadcrumb', 'FLEET STATUS')
@section('content')
@php($statusTones = ['normal' => 'good', 'out_of_stock' => 'danger', 'offline' => 'info', 'needs_restocking' => 'warning'])

<x-v.page-header eyebrow="Live fleet overview" title="Fleet Status" subtitle="Stock and last-report status for every active machine. Updates every minute while this tab is visible.">
    @if(Auth::user()->isManager())
        <x-slot:actions><a class="btn btn-lime" href="{{ route('machines.create') }}">+ Add machine</a></x-slot:actions>
    @endif
</x-v.page-header>

<div data-machine-dashboard data-refresh-ms="60000">
    <x-v.stats>
        <x-v.stat label="Active machines" :value="$machineCount" />
        <x-v.stat label="Normal" :value="$statusCounts['normal']" tone="text-brand-green" />
        <x-v.stat label="Offline" :value="$statusCounts['offline']" tone="text-sky-400" />
        <x-v.stat label="Out of stock" :value="$statusCounts['out_of_stock']" tone="text-brand-red" />
        <x-v.stat label="Needs restocking" :value="$statusCounts['needs_restocking']" tone="text-brand-orange" />
    </x-v.stats>

    <form method="GET" action="{{ route('fleet.index') }}" class="panel mb-4 p-4">
        <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto_auto] sm:items-end">
            <label class="field-label">Search machines<input class="field" name="q" value="{{ $search }}" placeholder="Code, name or location" maxlength="120"></label>
            <label class="field-label">Status<select class="field" name="status"><option value="all">All statuses</option>@foreach($statuses as $value => $label)<option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>@endforeach</select></label>
            <button class="btn btn-lime">Apply</button><a class="btn btn-dark" href="{{ route('fleet.index') }}">Reset</a>
        </div>
        <details class="mt-3 border-t border-ink-500 pt-3" @if($location !== '' || $age !== null) open @endif>
            <summary class="cursor-pointer text-xs font-bold text-zinc-300">More filters @if($location !== '' || $age !== null) · active @endif</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="field-label">Location contains<input class="field" name="location" value="{{ $location }}" placeholder="Area or address" maxlength="120"></label>
                <label class="field-label">Last report<select class="field" name="age"><option value="">Any age</option>@foreach([1, 2, 6, 24] as $hours)<option value="{{ $hours }}" @selected($age === $hours)>Older than {{ $hours }} {{ Str::plural('hour', $hours) }}</option>@endforeach</select></label>
            </div>
        </details>
    </form>

    <nav class="mb-3 flex flex-wrap gap-2" aria-label="Quick status filters">
        <a class="btn btn-sm {{ $statusFilter === 'all' ? 'btn-lime' : 'btn-dark' }}" href="{{ route('fleet.index', array_filter(['q' => $search, 'location' => $location, 'age' => $age])) }}">All ({{ $machineCount }})</a>
        @foreach($statuses as $value => $label)
            <a class="btn btn-sm {{ $statusFilter === $value ? 'btn-lime' : 'btn-dark' }}" href="{{ route('fleet.index', array_filter(['q' => $search, 'location' => $location, 'age' => $age, 'status' => $value])) }}">{{ $label }} ({{ $statusCounts[$value] }})</a>
        @endforeach
    </nav>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-400">
        <p>Showing {{ $machines->count() }} of {{ $machineCount }} active machines. Offline after {{ $offlineAfterHours }} {{ Str::plural('hour', $offlineAfterHours) }} without a report.</p>
        <div class="flex items-center gap-3"><time datetime="{{ $checkedAt->toIso8601String() }}">Checked {{ $checkedAt->format('H:i:s T') }}</time><a class="text-link" href="{{ request()->fullUrl() }}">Refresh now</a></div>
    </div>

    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 2xl:grid-cols-3">
        @forelse($machines as $machine)
            <article class="rounded-2xl border border-ink-500 bg-ink-600 p-4" data-status="{{ $machine->status }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        @if($machine->image_url)<img src="{{ $machine->image_url }}" alt="" class="h-12 w-12 rounded-lg object-cover" loading="lazy">@else<span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-ink-500 text-brand-orange"><x-v.icon name="machine" class="h-6 w-6" /></span>@endif
                        @if(Auth::user()->role === 'user')
                            <span class="min-w-0 text-xs font-black uppercase text-white">{{ $machine->code }}<span class="block truncate text-[11px] font-medium normal-case text-zinc-300">{{ $machine->name }}</span></span>
                        @else
                            <a href="{{ route('machines.show', $machine) }}" class="min-w-0 text-xs font-black uppercase text-white hover:text-brand-lime">{{ $machine->code }}<span class="block truncate text-[11px] font-medium normal-case text-zinc-300">{{ $machine->name }}</span></a>
                        @endif
                    </div>
                    <x-v.pill :tone="$statusTones[$machine->status]">{{ $statuses[$machine->status] }}</x-v.pill>
                </div>
                <p class="mt-3 text-[11px] text-zinc-400">{{ $machine->location }}</p>
                <div class="mt-3 flex flex-wrap justify-between gap-2 border-t border-ink-400 pt-3 text-[11px] text-zinc-400">
                    <span>{{ $machine->stocks->count() }} items · {{ $machine->low_count }} low · {{ $machine->out_count }} empty</span>
                    <span>Last report: {{ $machine->last_reported_at?->diffForHumans() ?? 'never' }}</span>
                </div>
            </article>
        @empty
            <div class="panel p-10 text-center text-zinc-400 md:col-span-2 2xl:col-span-3">
                @if($machineCount === 0)No active machines yet. @if(Auth::user()->isManager())<a class="text-link" href="{{ route('machines.create') }}">Add the first machine</a>@endif
                @else No machines match these filters. <a class="text-link" href="{{ route('fleet.index') }}">Clear filters</a>@endif
            </div>
        @endforelse
    </div>
</div>
@endsection
