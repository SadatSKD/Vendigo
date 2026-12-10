@extends('layouts.app')
@section('title', $routeView ? 'My Stops' : 'Field Today')
@section('breadcrumb', $routeView ? 'MY STOPS' : 'TODAY')
@section('content')
@php($nextStop = $stops->firstWhere('status', 'pending'))
<x-v.page-header eyebrow="Replenisher · Field work" :title="$routeView ? 'My Stops' : 'Today, '.now('Asia/Dhaka')->format('j M')" subtitle="Your assigned machines, directions, and restocking progress. Updates every 30 seconds while visible." />

<div data-field-dashboard data-refresh-ms="30000">

<x-v.stats>
    <x-v.stat label="To do today" :value="$pendingCount" tone="text-brand-orange" />
    <x-v.stat label="Completed today" :value="$completedCount" tone="text-brand-green" />
</x-v.stats>
<p class="mb-5 text-sm text-zinc-300">Today's progress: <strong class="text-white">{{ $completedCount }} of {{ $pendingCount + $completedCount }}</strong> stops complete.</p>
@if($pendingCount + $overdueCount + $upcomingCount === 0 && $unassignedCount > 0)
    <p class="mb-5 rounded-xl border border-ink-400 bg-ink-700 p-4 text-sm text-zinc-300">{{ $unassignedCount }} new restock {{ Str::plural('plan', $unassignedCount) }} {{ $unassignedCount === 1 ? 'is' : 'are' }} awaiting dispatch assignment. A plan appears in your stops after an operator assigns it to you.</p>
@endif
@if($overdueCount)<p class="mb-5 rounded-xl border border-orange-800 bg-orange-950/40 p-3 text-sm text-orange-200">{{ $overdueCount }} overdue {{ Str::plural('stop', $overdueCount) }} need attention. <a class="font-bold underline" href="{{ route('field.stops', ['tab' => 'overdue']) }}">View overdue</a></p>@endif

@if($nextStop && $tab === 'today' && !$routeView)
    <section class="panel mb-6 border-brand-lime p-5">
        <p class="text-[10px] font-black uppercase tracking-widest text-brand-lime">Next assigned stop</p>
        <h2 class="mt-2 text-xl font-black text-white">{{ $nextStop->machine->code }} · {{ $nextStop->machine->name }}</h2>
        <p class="mt-1 text-xs font-bold text-brand-lime">{{ $nextStop->reference }}</p>
        <p class="mt-1 text-sm text-zinc-300">{{ $nextStop->machine->location }}</p>
        <p class="mt-2 text-xs text-zinc-400">{{ $nextStop->items->whereNotNull('checked_at')->count() }} / {{ $nextStop->items->count() }} items checked · {{ $nextStop->items->sum(fn ($item) => $item->planned_quantity ?? $item->quantity_added) }} planned units</p>
        <div class="mt-4 flex flex-wrap gap-2">
            <a class="btn btn-lime min-h-11" href="{{ route('replenishments.show', $nextStop) }}">Open checklist</a>
            <a class="btn btn-dark min-h-11" href="{{ $nextStop->machine->directionsUrl() }}" target="_blank" rel="noopener noreferrer">Navigate ↗</a>
        </div>
    </section>
@elseif(!$routeView && $pendingCount === 0 && $completedCount === 0)
    <div class="panel mb-6 p-6 text-sm text-zinc-300">No stops are due today. Check the other tabs for upcoming or completed work.</div>
@endif

<x-v.section title="Assigned stops" subtitle="Search only your work. All and Completed include past receipts; unfinished undated tasks appear under Today." />
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1" aria-label="Stop lists">
    @foreach(['today' => 'Today', 'overdue' => 'Overdue', 'upcoming' => 'Upcoming', 'completed' => 'Completed', 'all' => 'All'] as $key => $label)
        <a href="{{ $routeView ? route('field.stops', ['tab' => $key]) : route('dashboard', ['tab' => $key]) }}" class="btn btn-sm min-h-10 {{ $tab === $key ? 'btn-lime' : 'btn-dark' }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}@if($key === 'overdue' && $overdueCount) · {{ $overdueCount }}@endif</a>
    @endforeach
</nav>
<form method="GET" action="{{ $routeView ? route('field.stops') : route('dashboard') }}" class="mb-4 flex flex-col gap-2 sm:flex-row">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <label class="sr-only" for="stop-search">Find an assigned stop</label>
    <input id="stop-search" class="field min-h-11 flex-1" name="q" value="{{ $search }}" placeholder="Find machine or location">
    <button class="btn btn-lime min-h-11">Search</button>
    @if($search !== '')<a class="btn btn-dark min-h-11" href="{{ $routeView ? route('field.stops', ['tab' => $tab]) : route('dashboard', ['tab' => $tab]) }}">Clear</a>@endif
</form>

<div class="grid gap-3 md:grid-cols-2">
    @forelse($stops as $stop)
        <article class="panel p-4">
            <div class="flex items-start justify-between gap-3"><strong class="text-sm text-white">{{ $stop->machine->code }} · {{ $stop->machine->name }}</strong><x-v.pill :tone="$stop->status === 'completed' ? 'good' : ($stop->service_date && $stop->service_date->toDateString() < now('Asia/Dhaka')->toDateString() ? 'danger' : 'warning')">{{ $stop->status === 'completed' ? 'Completed' : ($stop->service_date ? $stop->service_date->format('j M') : 'Date needed') }}</x-v.pill></div>
            <p class="mt-1 text-xs font-bold text-brand-lime">{{ $stop->reference }}</p>
            <p class="mt-2 text-xs text-zinc-300">{{ $stop->machine->location }}</p>
            <p class="mt-2 text-xs text-zinc-400">{{ $stop->items->whereNotNull('checked_at')->count() }} / {{ $stop->items->count() }} items checked · {{ $stop->status === 'completed' ? $stop->items->sum('quantity_added').' added' : $stop->items->sum(fn ($item) => $item->planned_quantity ?? $item->quantity_added).' planned units' }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <a class="btn btn-sm btn-lime min-h-11" href="{{ route('replenishments.show', $stop) }}">{{ $stop->status === 'completed' ? 'View receipt' : 'Open checklist' }}</a>
                <a class="btn btn-sm btn-dark min-h-11" href="{{ $stop->machine->directionsUrl() }}" target="_blank" rel="noopener noreferrer">Navigate ↗</a>
            </div>
        </article>
    @empty
        <div class="panel p-8 text-center text-sm text-zinc-400 md:col-span-2">No stops match this view. <a class="text-link" href="{{ route('field.stops', ['tab' => 'all']) }}">Show all assigned stops</a></div>
    @endforelse
</div>
</div>
@endsection
