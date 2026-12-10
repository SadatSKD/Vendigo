@extends('layouts.app')
@section('title', 'Update stock')
@section('breadcrumb', 'MACHINES / '.$machine->code.' / UPDATE STOCK')
@section('content')
<x-v.page-header eyebrow="Stock entry" title="Update machine stock" :subtitle="$machine->code.' · '.$machine->name">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Back to machine</a></x-slot:actions>
</x-v.page-header>

<div class="panel mb-5 p-4 text-sm text-zinc-300 sm:p-6">
    Enter the number you counted in the machine, not the number of units added. Leave a row blank to keep its current count.
    @if(!$machine->is_active)<p class="mt-2 text-amber-300">This machine is {{ strtolower($machine->lifecycleLabel()) }}. Counts can be prepared, but it will not appear in the live fleet until activated.</p>@endif
</div>

<form method="POST" action="{{ route('machines.stock.update', $machine) }}" data-stock-entry-form class="space-y-5">
    @csrf
    <div class="grid gap-3 lg:grid-cols-2">
        @foreach($machine->stocks as $stock)
            <div class="panel grid gap-3 p-4 sm:grid-cols-[auto_minmax(0,1fr)_8rem] sm:items-center">
                @if($stock->product?->image_url)<img src="{{ $stock->product->image_url }}" alt="" class="h-14 w-14 rounded-lg object-contain" loading="lazy">@else<div class="flex h-14 w-14 items-center justify-center rounded-lg bg-ink-500"><x-v.icon name="products" class="h-6 w-6" /></div>@endif
                <div><strong class="text-white">{{ $stock->product?->name ?? 'Former product' }}</strong><p class="text-xs text-zinc-400">Current: {{ $stock->quantity }} · Capacity: {{ $stock->capacity }}</p></div>
                <label class="field-label">Count now<input class="field" type="number" inputmode="numeric" min="0" max="{{ $stock->capacity }}" name="items[{{ $stock->id }}][quantity]" value="{{ old('items.'.$stock->id.'.quantity') }}" data-stock-count data-product="{{ $stock->product?->name ?? 'Former product' }}" data-current="{{ $stock->quantity }}" placeholder="No change"></label>
                <input type="hidden" name="items[{{ $stock->id }}][expected_quantity]" value="{{ $stock->quantity }}">
                @error('items.'.$stock->id.'.quantity')<p class="text-xs text-red-400 sm:col-span-3">{{ $message }}</p>@enderror
            </div>
        @endforeach
    </div>
    @if($machine->stocks->isEmpty())<div class="panel p-5 text-sm text-zinc-300">No products are configured for this machine yet.</div>@endif
    <div class="panel sticky bottom-3 z-10 grid gap-4 p-4 shadow-2xl sm:static sm:p-6">
        <label class="field-label">Reason for this count<input class="field" name="reason" value="{{ old('reason') }}" maxlength="255" required placeholder="Physical count, damaged stock, or correction"></label>
        <p class="text-xs text-zinc-400">Saving records the before and after count with your name and the time. It does not update the machine's last device report.</p>
        <div class="flex flex-wrap gap-3"><button class="btn btn-lime" @disabled($machine->stocks->isEmpty())>Save stock counts</button><a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Cancel</a></div>
    </div>
</form>
@endsection
