@extends('layouts.app')
@section('title', 'Replenishment '.$replenishment->reference)
@section('breadcrumb', 'REPLENISHMENT / '.$replenishment->reference)
@section('content')
@php
    $user = Auth::user();
    $routeMapKey = config('services.google_maps.browser_key');
    $pending = $replenishment->status === 'pending';
    $canComplete = $pending && $user->role === 'replenisher' && (int) $replenishment->assigned_to === (int) $user->id;
    $checkedCount = $replenishment->status === 'completed' ? $replenishment->items->count() : $replenishment->items->whereNotNull('checked_at')->count();
@endphp

<x-v.page-header :eyebrow="$replenishment->machine->code.' · '.$replenishment->machine->location" :title="$replenishment->machine->name" :subtitle="$replenishment->reference.' · '.($replenishment->service_date?->format('j M Y') ?? 'Date not set')">
    <x-slot:actions>
        <a class="btn btn-dark" href="{{ $user->role === 'replenisher' ? route('field.stops') : route('replenishments.index') }}">Back to {{ $user->role === 'replenisher' ? 'my stops' : 'board' }}</a>
        @if($pending && $user->isManager())<a class="btn btn-teal" href="{{ route('replenishments.plan.edit', $replenishment) }}">Review plan</a>@endif
        <a class="btn btn-lime" href="{{ $replenishment->machine->directionsUrl() }}" target="_blank" rel="noopener noreferrer">Navigate ↗</a>
        <x-v.pill :tone="$pending ? 'warning' : ($replenishment->status === 'cancelled' ? 'danger' : 'good')">{{ $pending ? 'To do' : ucfirst($replenishment->status) }}</x-v.pill>
    </x-slot:actions>
</x-v.page-header>
@if($replenishment->status === 'cancelled')
    <p class="mb-4 rounded-xl border border-red-800 bg-red-950/40 p-3 text-sm text-red-200">This stop was cancelled {{ $replenishment->cancelled_at?->diffForHumans() }}. {{ $replenishment->cancellation_reason }} Saved checklist progress is retained, but this stop can no longer be completed.</p>
@endif

@if($user->isManager() && $pending)
    <details class="panel mb-4 p-4"><summary class="cursor-pointer text-sm font-bold text-orange-300">Cancel this task</summary>
        <form class="mt-3 flex flex-col gap-2 sm:flex-row" method="POST" action="{{ route('replenishments.cancel', $replenishment) }}">@csrf
            <input class="field flex-1" name="reason" required minlength="5" maxlength="500" placeholder="Reason for cancellation" aria-label="Cancellation reason">
            <button class="btn btn-dark">Cancel task</button>
        </form>
    </details>
@elseif($user->isManager() && in_array($replenishment->status, ['completed', 'cancelled'], true))
    <details class="panel mb-4 p-4"><summary class="cursor-pointer text-sm font-bold text-brand-lime">Retry current low-stock items</summary>
        <p class="mt-2 text-xs text-zinc-400">Creates a new unassigned task only if this machine is active, still low, and has no open task.</p>
        <form class="mt-3 flex flex-col gap-2 sm:flex-row" method="POST" action="{{ route('replenishments.retry', $replenishment) }}">@csrf
            <input class="field flex-1" name="reason" required minlength="5" maxlength="500" placeholder="Why is another visit needed?" aria-label="Retry reason">
            <button class="btn btn-teal">Create retry plan</button>
        </form>
    </details>
@endif

@if($replenishment->machine->latitude === null || $replenishment->machine->longitude === null)
    <p class="mb-4 rounded-xl border border-orange-800 bg-orange-950/40 p-3 text-xs text-orange-200">The machine has no verified map pin. Directions will use the written address; confirm the destination in Google Maps before travelling.</p>
@endif

<div class="mb-5 grid gap-3 sm:grid-cols-3">
    <div class="stat-card"><span class="stat-label">Checklist</span><strong class="stat-value text-brand-lime">{{ $checkedCount }} / {{ $replenishment->items->count() }}</strong></div>
    <div class="stat-card"><span class="stat-label">{{ $pending ? 'Planned load' : 'Units loaded' }}</span><strong class="stat-value">{{ $replenishment->items->sum(fn ($item) => $pending ? ($item->planned_quantity ?? $item->quantity_added) : $item->quantity_added) }}</strong></div>
    <div class="stat-card"><span class="stat-label">Site contact</span><strong class="mt-2 block text-sm text-white">{{ $replenishment->machine->contact_person ?: 'Not recorded' }}</strong></div>
</div>

@if($pending && $user->isManager())
    @if(!$replenishment->assigned_to)<p class="mb-4 rounded-xl border border-teal-800 bg-teal-950/40 p-4 text-sm text-teal-100">This plan is unassigned. Select a replenisher and service date below; it will then appear in that worker's My Stops page. The checklist is available after assignment.</p>@endif
    @if($replenishment->needs_review)<p class="mb-4 rounded-xl border border-orange-700 bg-orange-950/40 p-4 text-sm text-orange-100">This plan needs dispatch review before assignment. <a class="font-bold underline" href="{{ route('replenishments.plan.edit', $replenishment) }}">Review planned quantities</a>.</p>@endif
    <form method="POST" action="{{ route('replenishments.assign', $replenishment) }}" class="panel mb-5 grid gap-3 p-4 sm:grid-cols-[1fr_12rem_auto] sm:items-end">
        @csrf
        <label class="field-label">Assign replenisher
            <select class="field" name="assigned_to" required><option value="">Select worker</option>@foreach($replenishers as $person)<option value="{{ $person->id }}" @selected((int) $replenishment->assigned_to === $person->id)>{{ $person->name }}</option>@endforeach</select>
        </label>
        <label class="field-label">Service date<input class="field" type="date" name="service_date" value="{{ old('service_date', $replenishment->service_date?->toDateString() ?? now('Asia/Dhaka')->toDateString()) }}" required></label>
        <button class="btn btn-purple min-h-11">Save assignment</button>
        @if($replenishment->items->whereNotNull('checked_at')->isNotEmpty() || $replenishment->items->whereNotNull('actual_quantity_added')->isNotEmpty())
            <label class="sm:col-span-full flex items-center gap-2 text-xs text-orange-200"><input type="checkbox" name="reset_progress" value="1"> If changing worker, reset the previous worker's saved checklist.</label>
            @error('reset_progress')<p class="sm:col-span-full text-xs text-red-300">{{ $message }}</p>@enderror
        @endif
    </form>
@endif

@if($pending && $replenishment->assigned_to)
    <section class="panel mb-5 p-4" data-route-estimate data-endpoint="{{ route('replenishments.travel-time', $replenishment) }}" data-token="{{ csrf_token() }}">
        <h2 class="text-sm font-black text-white">Route to this machine</h2>
        <p class="mt-1 text-xs text-zinc-400">Preview the driving route from your current position or a starting address. Location is used for this request only.</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            <input class="field min-h-11 flex-1" data-origin-address placeholder="Or type your starting address" aria-label="Starting address">
            <button class="btn btn-dark min-h-11" type="button" data-route-button>Preview route</button>
        </div>
        <p class="mt-2 text-xs text-zinc-400" data-route-result role="status">Use Navigate for turn-by-turn directions.</p>
        @if($routeMapKey)
            <details data-route-map data-map-key="{{ $routeMapKey }}" class="mt-4 hidden rounded-xl border border-ink-500 bg-ink-600 p-3" open>
                <summary class="cursor-pointer text-sm font-bold text-white">Route map preview</summary>
                <div data-route-map-canvas class="mt-3 h-64 w-full overflow-hidden rounded-lg sm:h-80" role="region" aria-label="Driving route map to {{ $replenishment->machine->name }}"></div>
                <p class="mt-2 text-xs text-zinc-300" data-route-map-status role="status">Loading route map…</p>
            </details>
        @endif
    </section>
@endif

@if($canComplete)
    <form method="POST" action="{{ route('replenishments.complete', $replenishment) }}" data-stop-form class="panel">
        @csrf
        <div class="p-4 sm:p-5">
            <h2 class="text-base font-black text-white">Restock checklist</h2>
            <p class="mt-1 text-xs text-zinc-400">Enter actual units, then check each item. Save progress any time; stock changes only when you complete the stop.</p>
        </div>
        <div class="divide-y divide-ink-500">
            @foreach($replenishment->items as $item)
                @php($stock = $stocks->get($item->product_id))
                @php($planned = $item->planned_quantity ?? $item->quantity_added)
                @php($quantity = old('items.'.$item->id.'.quantity', $item->actual_quantity_added ?? ($stock ? min($planned, max(0, $stock->capacity - $stock->quantity)) : $planned)))
                <div class="p-4 sm:p-5" data-stop-line>
                    <div class="flex items-start gap-3">
                        @if($item->product->image_url)<img src="{{ $item->product->image_url }}" alt="" class="h-14 w-14 shrink-0 rounded-xl bg-white object-contain p-1" loading="lazy">@else<span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-ink-500"><x-v.icon name="products" class="h-6 w-6" /></span>@endif
                        <div class="min-w-0 flex-1"><h3 class="font-bold text-white">{{ $item->product->name }}</h3><p class="mt-1 text-xs text-zinc-400">{{ $stock ? $stock->quantity.' in machine · '.max(0, $stock->capacity - $stock->quantity).' room' : 'Slot removed' }} · {{ $planned }} planned @if($item->suggested_quantity !== null && $item->suggested_quantity !== $planned)· {{ $item->suggested_quantity }} auto suggested @endif</p>@if($item->planning_note)<p class="mt-1 text-xs text-orange-300">Dispatch note: {{ $item->planning_note }}</p>@endif</div>
                    </div>
                    <div class="mt-4 grid gap-3 sm:grid-cols-[10rem_1fr] sm:items-end">
                        <label class="field-label">Actual units loaded<input class="field min-h-11" data-stop-quantity type="number" inputmode="numeric" min="0" @if($stock) max="{{ max(0, $stock->capacity - $stock->quantity) }}" @endif name="items[{{ $item->id }}][quantity]" value="{{ $quantity }}" aria-label="Actual units loaded for {{ $item->product->name }}"></label>
                        <label class="field-label">Reason if zero units<input class="field min-h-11" data-stop-reason name="items[{{ $item->id }}][exception_reason]" value="{{ old('items.'.$item->id.'.exception_reason', $item->exception_reason ?? ($planned === 0 ? $item->planning_note : null)) }}" placeholder="E.g. unavailable stock or blocked slot"></label>
                    </div>
                    <label class="mt-4 flex min-h-11 items-center gap-3 rounded-xl border border-ink-400 bg-ink-600 px-3 text-sm font-bold text-white"><input type="checkbox" class="h-5 w-5 rounded border-ink-400 text-brand-lime focus:ring-brand-lime" data-stop-check name="items[{{ $item->id }}][checked]" value="1" @checked(old('items.'.$item->id.'.checked', $item->checked_at !== null))> Restocked / reviewed</label>
                    @error('items.'.$item->id)<p class="mt-2 text-xs text-red-400">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        <div class="grid gap-3 border-t border-ink-500 p-4 sm:p-5 md:grid-cols-[10rem_1fr]">
            <label class="field-label">Duration (minutes)<input class="field min-h-11" type="number" inputmode="numeric" min="0" max="1440" name="duration_minutes" value="{{ old('duration_minutes', 20) }}" required></label>
            <label class="field-label">Stop notes<textarea class="field" name="notes" rows="2" placeholder="Optional notes for dispatch">{{ old('notes') }}</textarea></label>
        </div>
        <div class="sticky bottom-16 z-10 flex flex-col gap-2 border-t border-ink-500 bg-ink-900/95 p-4 backdrop-blur sm:static sm:flex-row sm:justify-end">
            <button class="btn btn-dark min-h-11" type="submit" formnovalidate formaction="{{ route('replenishments.progress', $replenishment) }}">Save progress</button>
            <button class="btn btn-teal min-h-11" type="submit" data-complete-button>Complete stop and update stock</button>
        </div>
        <p class="px-4 pb-4 text-xs text-zinc-500" data-checklist-status role="status">{{ $checkedCount }} of {{ $replenishment->items->count() }} items checked.</p>
    </form>
@else
    <section class="panel p-4 sm:p-5">
        <h2 class="text-base font-black text-white">{{ $pending ? 'Task details' : ($replenishment->status === 'cancelled' ? 'Cancelled task record' : 'Completion receipt') }}</h2>
        @if($replenishment->notes)<p class="mt-2 text-sm text-zinc-300">{{ $replenishment->notes }}</p>@endif
        <div class="mt-4 divide-y divide-ink-500 border-t border-ink-500">
            @foreach($replenishment->items as $item)
                <div class="flex items-center justify-between gap-3 py-3 text-sm"><span class="text-white">{{ $item->product->name }}@if($item->exception_reason)<small class="mt-1 block text-orange-300">{{ $item->exception_reason }}</small>@endif</span><strong class="whitespace-nowrap text-brand-lime">{{ $replenishment->status === 'completed' ? '+'.$item->quantity_added.' · '.$item->quantity_after.' after' : 'Planned '.($item->planned_quantity ?? $item->quantity_added) }}</strong></div>
            @endforeach
        </div>
        @if($replenishment->status === 'completed')<p class="mt-3 text-xs text-zinc-400">Completed {{ $replenishment->completed_at?->timezone('Asia/Dhaka')->format('j M Y, H:i') }} by {{ $replenishment->replenisher?->name ?? '—' }} · {{ $replenishment->duration_minutes }} min</p>@endif
    </section>
@endif
@endsection
