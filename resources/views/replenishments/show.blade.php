@extends('layouts.app')
@section('title', 'Replenishment '.$replenishment->reference)
@section('breadcrumb', 'REPLENISHMENT / '.$replenishment->reference)
@section('content')
@php
    $user = Auth::user();
    $pending = $replenishment->status === 'pending';
    $canComplete = $pending && ($user->isManager() || (int) $replenishment->assigned_to === (int) $user->id);
    $who = $replenishment->replenisher?->name ?? $replenishment->assignee?->name ?? 'Unassigned';
@endphp

<x-v.page-header :eyebrow="$replenishment->machine->code.' · '.$replenishment->machine->location" :title="$replenishment->reference" :subtitle="trim($replenishment->machine->name.' · '.$replenishment->machine->model, ' ·')">
    <x-slot:actions>
        <a class="btn btn-dark" href="{{ route('replenishments.index') }}">Back to history</a>
        <x-v.pill :tone="$pending ? 'warning' : 'good'">{{ $replenishment->status }}</x-v.pill>
    </x-slot:actions>
</x-v.page-header>

<x-v.stats>
    <x-v.stat label="Created" :value="$replenishment->created_at->format('M d')" :hint="$replenishment->created_at->format('H:i')" />
    <x-v.stat label="Replenisher" :value="$who" />
    <x-v.stat label="Units added" :value="$replenishment->items->sum('quantity_added')" :hint="$pending ? 'Suggested' : null" />
    <x-v.stat label="Duration" :value="$replenishment->duration_minutes !== null ? $replenishment->duration_minutes.' min' : '—'" />
</x-v.stats>

@if($pending && $user->isManager())
    <form method="POST" action="{{ route('replenishments.assign', $replenishment) }}" class="panel mb-5 flex flex-col gap-3 p-4 sm:flex-row sm:items-end sm:p-5">
        @csrf
        <label class="field-label flex-1">Assign replenishment task
            <select class="field" name="assigned_to" required>
                <option value="">Select replenisher</option>
                @foreach($replenishers as $person)
                    <option value="{{ $person->id }}" @selected((int) $replenishment->assigned_to === $person->id)>{{ $person->name }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn btn-purple">Assign task</button>
    </form>
@endif

<{{ $canComplete ? 'form' : 'div' }} @if($canComplete) method="POST" action="{{ route('replenishments.complete', $replenishment) }}" @endif class="panel">
    @if($canComplete)@csrf @endif
    <div class="p-4 sm:p-5">
        <h2 class="text-xs font-black uppercase italic">Item quantities</h2>
        <p class="mt-1 text-[11px] text-zinc-500">{{ $canComplete ? 'Enter the units you actually loaded into each slot.' : 'Before, added and final machine stock.' }}</p>
    </div>
    <table class="rtable">
        <thead><tr><th>Item</th><th>Before</th><th>{{ $canComplete ? 'Units to add' : 'Added' }}</th><th>After / capacity</th><th>Level</th></tr></thead>
        <tbody>
        @foreach($replenishment->items as $item)
            @php($stock = $stocks->get($item->product_id))
            <tr>
                <td data-label="Item" class="md:font-bold md:text-white">{{ $item->product->name }}</td>
                <td data-label="Before">{{ $pending && $stock ? $stock->quantity : $item->quantity_before }}</td>
                <td data-label="{{ $canComplete ? 'Units to add' : 'Added' }}">
                    @if($canComplete)
                        <input class="field w-24" type="number" inputmode="numeric" min="0" @if($stock) max="{{ max(0, $stock->capacity - $stock->quantity) }}" @endif name="items[{{ $item->id }}]" value="{{ old('items.'.$item->id, $item->quantity_added) }}" required aria-label="Units to add for {{ $item->product->name }}">
                    @elseif($pending)
                        <span class="text-zinc-500">Suggested: {{ $item->quantity_added }}</span>
                    @else
                        +{{ $item->quantity_added }}
                    @endif
                </td>
                <td data-label="After / capacity">{{ $pending ? ($stock ? $stock->quantity.' → '.min($stock->capacity, $stock->quantity + $item->quantity_added) : '—') : $item->quantity_after }}@if($stock) <span class="text-zinc-600">/ {{ $stock->capacity }}</span>@endif</td>
                <td data-label="Level"><x-v.pill :tone="$pending ? 'warning' : 'good'">{{ $pending ? 'Pending' : 'Restocked' }}</x-v.pill></td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if($canComplete)
        <div class="grid gap-4 border-t border-ink-500 p-4 sm:p-5 md:grid-cols-[10rem_1fr_auto] md:items-end">
            <label class="field-label">Duration (minutes)
                <input class="field" type="number" inputmode="numeric" min="0" max="1440" name="duration_minutes" value="{{ old('duration_minutes', 20) }}" required>
            </label>
            <label class="field-label">Notes
                <textarea class="field" name="notes" rows="2" placeholder="Optional replenishment notes">{{ old('notes') }}</textarea>
            </label>
            <button class="btn btn-teal w-full md:w-auto">Mark replenishment complete</button>
        </div>
    @elseif($pending)
        <p class="border-t border-ink-500 p-4 text-[11px] text-zinc-400 sm:p-5">This task is assigned to {{ $replenishment->assignee?->name ?? 'no one yet' }}. Only the assigned user or a manager can complete it.</p>
    @else
        <div class="border-t border-ink-500 p-4 text-[11px] text-zinc-400 sm:p-5">
            @if($replenishment->notes)<p class="mb-2 text-zinc-300">{{ $replenishment->notes }}</p>@endif
            <p>Completed {{ $replenishment->completed_at?->format('M d, Y · H:i') }} by {{ $replenishment->replenisher?->name ?? '—' }}</p>
        </div>
    @endif
</{{ $canComplete ? 'form' : 'div' }}>
@endsection
