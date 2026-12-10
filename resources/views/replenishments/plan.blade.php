@extends('layouts.app')
@section('title', 'Review restock plan')
@section('breadcrumb', 'REPLENISHMENT / PLAN')
@section('content')
<x-v.page-header eyebrow="Dispatch plan · {{ $replenishment->reference }}" title="Review restock plan" :subtitle="$replenishment->machine->code.' · '.$replenishment->machine->name.' · '.$replenishment->machine->location">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('replenishments.show', $replenishment) }}">Back to task</a></x-slot:actions>
</x-v.page-header>

@if($replenishment->needs_review)
    <p class="mb-4 rounded-xl border border-orange-700 bg-orange-950/40 p-4 text-sm text-orange-100">New alerts or unverified machine readings need dispatch review. Check each line and save this plan before assigning it.</p>
@endif
@if(!$replenishment->machine->last_stock_reported_at)
    <p class="mb-4 rounded-xl border border-orange-700 bg-orange-950/40 p-4 text-sm text-orange-100">No machine-origin stock report has been recorded. Confirm quantities before sending a replenisher.</p>
@endif
<p class="mb-4 text-sm text-zinc-400">Machine stock was last reported {{ $replenishment->machine->last_stock_reported_at?->timezone('Asia/Dhaka')->format('j M Y, H:i') ?? 'never' }}. Planned units guide the worker; actual units are entered at the stop. Saving here does not change machine stock.</p>

<form method="POST" action="{{ route('replenishments.plan.update', $replenishment) }}" class="panel mb-6">
    @csrf @method('PATCH')
    <input type="hidden" name="plan_version" value="{{ $replenishment->plan_version }}">
    @error('plan_version')<p class="p-4 text-sm text-red-300">{{ $message }}</p>@enderror
    @error('items')<p class="p-4 text-sm text-red-300">{{ $message }}</p>@enderror
    <div class="border-b border-ink-500 p-4"><h2 class="font-black text-white">Products and quantities</h2><p class="mt-1 text-xs text-zinc-400">Set zero to exclude an existing item, with a reason. Add other products already stocked in this machine by entering a positive quantity.</p></div>
    <div class="divide-y divide-ink-500">
        @foreach($stocks as $stock)
            @php($item = $replenishment->items->firstWhere('product_id', $stock->product_id))
            @php($alert = $openAlerts->get($stock->product_id))
            @php($room = max(0, (int) $stock->capacity - (int) $stock->quantity))
            <div class="grid gap-3 p-4 md:grid-cols-[minmax(0,2fr)_repeat(3,minmax(5rem,1fr))] md:items-end">
                <div class="flex items-center gap-3">
                    @if($stock->product->image_url)<img src="{{ $stock->product->image_url }}" alt="" class="h-12 w-12 rounded-lg bg-white object-contain p-1">@endif
                    <div><strong class="text-sm text-white">{{ $stock->product->name }}</strong><p class="text-xs text-zinc-400">{{ $item ? 'In plan' : ($alert ? 'New low-stock alert' : 'Available to add') }} · {{ $stock->quantity }} in machine / {{ $stock->capacity }} capacity</p></div>
                </div>
                <div class="text-sm text-zinc-300"><span class="block text-xs text-zinc-500">Auto suggestion</span>{{ $item?->suggested_quantity ?? ($alert ? $room : '—') }}</div>
                <div class="text-sm text-zinc-300"><span class="block text-xs text-zinc-500">Free capacity</span>{{ $room }}</div>
                <label class="field-label">Planned units
                    <input class="field min-h-11" type="number" inputmode="numeric" min="0" max="{{ $room }}" name="items[{{ $stock->id }}][quantity]" value="{{ old('items.'.$stock->id.'.quantity', $item?->planned_quantity ?? ($item?->quantity_added ?? 0)) }}" required>
                    @error('items.'.$stock->id.'.quantity')<span class="text-xs text-red-300">{{ $message }}</span>@enderror
                </label>
                <label class="field-label md:col-span-full">Reason if planned units are zero
                    <input class="field" name="items[{{ $stock->id }}][reason]" value="{{ old('items.'.$stock->id.'.reason', $item?->planning_note) }}" maxlength="255" placeholder="E.g. warehouse item unavailable">
                    @error('items.'.$stock->id.'.reason')<span class="text-xs text-red-300">{{ $message }}</span>@enderror
                </label>
            </div>
        @endforeach
    </div>
    @if($replenishment->items->whereNotNull('checked_at')->isNotEmpty() || $replenishment->items->whereNotNull('actual_quantity_added')->isNotEmpty())
        <label class="m-4 flex items-start gap-3 rounded-xl border border-orange-700 bg-orange-950/40 p-4 text-sm text-orange-100"><input type="checkbox" name="reset_progress" value="1" class="mt-1" @checked(old('reset_progress'))> I understand that saving this plan resets the worker's saved checklist progress and notifies them.</label>
        @error('reset_progress')<p class="px-4 text-xs text-red-300">{{ $message }}</p>@enderror
    @endif
    <div class="flex justify-end border-t border-ink-500 p-4"><button class="btn btn-lime min-h-11">Save plan</button></div>
</form>

<section class="panel p-4"><h2 class="font-black text-white">Plan activity</h2><ul class="mt-3 space-y-2 text-sm text-zinc-400">
    @forelse($events as $event)<li>{{ \Carbon\Carbon::parse($event->created_at)->timezone('Asia/Dhaka')->format('j M, H:i') }} · {{ str_replace('_', ' ', ucfirst($event->action)) }}</li>
    @empty<li>No planning events yet.</li>@endforelse
</ul></section>
@endsection
