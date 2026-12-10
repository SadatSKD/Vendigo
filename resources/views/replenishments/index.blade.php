@extends('layouts.app')
@section('title', 'Replenishment Board')
@section('breadcrumb', 'REPLENISHMENT')
@section('content')
@php($manager = Auth::user()->isManager())

<x-v.page-header eyebrow="Operator workflow" title="Replenishment Board" subtitle="Assign pending stops, then review completed work and item quantities.">
    <x-slot:actions>
        <a class="btn btn-dark" href="{{ route('replenishments.export', request()->only(['q', 'machine', 'replenisher', 'from', 'to'])) }}">Export CSV</a>
        @if($manager)
            <form method="POST" action="{{ route('replenishments.generate') }}">@csrf<button class="btn btn-teal">Generate tasks</button></form>
        @endif
    </x-slot:actions>
</x-v.page-header>

<x-v.stats>
    <x-v.stat label="Replenishments" :value="$stats['total']" hint="All records" />
    <x-v.stat label="Units restocked" :value="$stats['units']" hint="Completed tasks only" tone="text-brand-green" />
    <x-v.stat label="Avg. duration" :value="$stats['duration'].' min'" hint="Completed tasks" />
    <x-v.stat label="Pending tasks" :value="$stats['pending']" hint="Waiting to be restocked" tone="text-brand-orange" />
</x-v.stats>

<x-v.section title="Active plans" subtitle="Review planned loads and assign a replenisher. New low-stock alerts are planned automatically." />
<form method="GET" class="mb-4 flex flex-col gap-2 sm:flex-row">
    <input class="field flex-1" name="active_q" value="{{ request('active_q') }}" placeholder="Search active reference, machine, product, worker…" aria-label="Search active plans">
    <select class="field sm:w-44" name="active_stage" aria-label="Active plan stage"><option value="">All active plans</option><option value="review" @selected(request('active_stage') === 'review')>Needs review</option><option value="unassigned" @selected(request('active_stage') === 'unassigned')>Unassigned</option><option value="assigned" @selected(request('active_stage') === 'assigned')>Assigned</option></select>
    <button class="btn btn-lime">Search</button><a class="btn btn-dark" href="{{ route('replenishments.index') }}">Reset</a>
</form>
@if($stats['review'])<p class="mb-4 text-sm text-orange-300">{{ $stats['review'] }} active {{ Str::plural('plan', $stats['review']) }} need dispatch review.</p>@endif
<div class="mb-6 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
    @forelse($pendingTasks as $task)
        <a class="panel block p-4 hover:bg-ink-500" href="{{ route('replenishments.show', $task) }}">
            <div class="flex items-start justify-between gap-2"><strong class="text-sm text-white">{{ $task->machine->code }} · {{ $task->machine->name }}</strong><x-v.pill :tone="$task->needs_review ? 'danger' : ($task->assigned_to ? 'info' : 'warning')">{{ $task->needs_review ? 'Needs review' : ($task->assigned_to ? 'Assigned' : 'Unassigned') }}</x-v.pill></div>
            <p class="mt-2 text-xs text-zinc-400">{{ $task->reference }} · {{ $task->assignee?->name ?? 'Choose a field worker' }} · {{ $task->service_date?->format('j M') ?? 'Date not set' }}</p>
            <p class="mt-3 text-xs text-zinc-300">@foreach($task->items->take(3) as $item){{ $item->product?->name }} × {{ $item->planned_quantity ?? $item->quantity_added }}{{ !$loop->last ? ' · ' : '' }}@endforeach@if($task->items_count > 3) · +{{ $task->items_count - 3 }} more@endif</p>
            <p class="mt-2 text-xs text-zinc-400">{{ $task->items_count }} items · {{ $task->items->sum(fn ($item) => $item->planned_quantity ?? $item->quantity_added) }} planned units</p>
            <span class="mt-3 inline-block text-xs font-bold text-brand-lime">{{ $task->needs_review ? 'Review plan' : ($task->assigned_to ? 'View task' : 'Review and assign') }} →</span>
        </a>
    @empty
        <div class="panel p-6 text-sm text-zinc-400 md:col-span-2 xl:col-span-3">No active plans match this view. Low-stock items are added automatically; use Generate tasks to repair a missed scan.</div>
    @endforelse
</div>

<x-v.section title="Tasks & history" subtitle="Search assignments and completed replenishments" />

<form method="GET" class="mb-4 grid grid-cols-1 gap-2 xs:grid-cols-2 lg:grid-cols-[repeat(5,minmax(0,1fr))_auto]">
    <input class="field xs:col-span-2 lg:col-span-full" name="q" value="{{ request('q') }}" placeholder="Search ID, machine, item, person…" aria-label="Search">
    <select class="field" name="machine" aria-label="Machine">
        <option value="">All machines</option>
        @foreach($machines as $machine)
            <option value="{{ $machine->id }}" @selected((string) request('machine') === (string) $machine->id)>{{ $machine->code }}</option>
        @endforeach
    </select>
    <select class="field" name="replenisher" aria-label="Replenisher">
        <option value="">All replenishers</option>
        @foreach($replenishers as $person)
            <option value="{{ $person->id }}" @selected((string) request('replenisher') === (string) $person->id)>{{ $person->name }}</option>
        @endforeach
    </select>
    <select class="field" name="status" aria-label="Status">
        <option value="">All statuses</option>
        <option value="completed" @selected(request('status') === 'completed')>Completed</option>
        <option value="pending" @selected(request('status') === 'pending')>Pending</option>
        <option value="cancelled" @selected(request('status') === 'cancelled')>Cancelled</option>
    </select>
    <label class="field-label"><span class="lg:sr-only">From</span><input class="field" type="date" name="from" value="{{ request('from') }}" aria-label="From date"></label>
    <label class="field-label"><span class="lg:sr-only">To</span><input class="field" type="date" name="to" value="{{ request('to') }}" aria-label="To date"></label>
    <div class="flex items-end gap-2 xs:col-span-2 lg:col-span-1">
        <button class="btn btn-lime flex-1">Filter</button>
        <a class="btn btn-dark flex-1" href="{{ route('replenishments.index') }}">Reset</a>
    </div>
</form>

<div class="panel">
    <table class="rtable">
        <thead><tr><th>ID</th><th>Machine</th><th>Replenisher</th><th>Date</th><th>Items</th><th>Units</th><th>Duration</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($records as $record)
            <tr>
                <td data-label="ID"><a class="text-link" href="{{ route('replenishments.show', $record) }}">{{ $record->reference }}</a></td>
                <td data-label="Machine"><span class="text-right md:text-left"><strong class="block font-black text-white">{{ $record->machine->code }}</strong><small class="block text-[10px] text-zinc-500">{{ $record->machine->name }}</small></span></td>
                <td data-label="Replenisher">{{ $record->replenisher?->name ?? ($record->assignee?->name ?? 'Unassigned') }}</td>
                <td data-label="Date">{{ ($record->completed_at ?? $record->cancelled_at)?->format('M d, H:i') ?? '—' }}</td>
                <td data-label="Items">{{ $record->items_count }} {{ Str::plural('item', $record->items_count) }}</td>
                <td data-label="Units">@if($record->status === 'completed'){{ $record->units }}@else<span class="text-zinc-500" title="Suggested quantity">~{{ $record->units }}</span>@endif</td>
                <td data-label="Duration">{{ $record->duration_minutes !== null ? $record->duration_minutes.' min' : '—' }}</td>
                <td data-label="Status"><x-v.pill :tone="$record->status === 'completed' ? 'good' : ($record->status === 'cancelled' ? 'danger' : 'warning')">{{ $record->status }}</x-v.pill></td>
            </tr>
        @empty
            <tr><td colspan="8" class="cell-empty">No replenishment records found. Generate tasks from active low-stock alerts.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($records->hasPages())<div class="border-t border-ink-500 p-4">{{ $records->links() }}</div>@endif
</div>
@endsection
