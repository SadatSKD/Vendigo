@extends('layouts.app')
@section('title', 'Replenishment History')
@section('breadcrumb', 'REPLENISHMENT / HISTORY')
@section('content')
@php($manager = Auth::user()->isManager())

<x-v.page-header eyebrow="Field operations" title="Replenishment History" subtitle="Every restock with time, replenisher and item quantities.">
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
                <td data-label="Date">{{ $record->completed_at?->format('M d, H:i') ?? '—' }}</td>
                <td data-label="Items">{{ $record->items_count }} {{ Str::plural('item', $record->items_count) }}</td>
                <td data-label="Units">@if($record->status === 'completed'){{ $record->units }}@else<span class="text-zinc-500" title="Suggested quantity">~{{ $record->units }}</span>@endif</td>
                <td data-label="Duration">{{ $record->duration_minutes !== null ? $record->duration_minutes.' min' : '—' }}</td>
                <td data-label="Status"><x-v.pill :tone="$record->status === 'completed' ? 'good' : 'warning'">{{ $record->status }}</x-v.pill></td>
            </tr>
        @empty
            <tr><td colspan="8" class="cell-empty">No replenishment records found. Generate tasks from active low-stock alerts.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($records->hasPages())<div class="border-t border-ink-500 p-4">{{ $records->links() }}</div>@endif
</div>
@endsection
