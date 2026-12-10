@extends('layouts.app')
@section('title', 'Low Stock Threshold Settings')
@section('breadcrumb', 'LOW STOCK ALERT / THRESHOLD SETTINGS')
@section('content')

<x-v.page-header eyebrow="Inventory rules" title="Threshold Settings" subtitle="Priority: item override → machine threshold → merchant default.">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('low-stock.index') }}">Back to alerts</a></x-slot:actions>
</x-v.page-header>
@unless($canEdit)<div class="panel mb-4 border border-sky-800 p-4 text-sm text-sky-200">You can inspect the effective thresholds. An admin changes these rules.</div>@endunless

@if($canEdit)
<form method="POST" action="{{ route('low-stock.thresholds.update') }}">
    @csrf @method('PUT')
@endif

    <div class="panel mb-4 flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
        <div>
            <h2 class="text-sm font-black uppercase italic">Merchant default threshold</h2>
            <p class="mt-1 text-[11px] text-zinc-500">Used when a machine or item has no custom threshold.</p>
        </div>
        <label class="field-label sm:w-40">Default units
            <input class="field" type="number" min="0" max="100000" name="default_low_stock_threshold" value="{{ old('default_low_stock_threshold', $settings->default_low_stock_threshold) }}" @disabled(! $canEdit) required>
        </label>
    </div>

    <div class="mb-5 rounded-lg bg-sky-950 px-4 py-3 text-[11px] font-bold italic text-sky-200">An alert fires when current quantity is less than or equal to the effective threshold.</div>

    <div class="grid gap-4">
    @forelse($machines as $machine)
        <section class="panel">
            <div class="flex flex-col gap-3 bg-ink-700 p-4 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                <div class="min-w-0">
                    <h3 class="truncate text-xs font-black uppercase italic">{{ $machine->code }} · {{ $machine->name }}</h3>
                    <p class="mt-1 truncate text-[11px] text-zinc-500">{{ $machine->location }}</p>
                </div>
                <label class="field-label sm:w-44">Machine threshold
                    <input class="field" type="number" min="0" max="100000" name="machines[{{ $machine->id }}][threshold]" value="{{ old('machines.'.$machine->id.'.threshold', $machine->threshold) }}" placeholder="Default" @disabled(! $canEdit)>
                </label>
            </div>
            <table class="rtable">
                <thead><tr><th>Item</th><th>Current stock</th><th>Effective threshold</th><th>Item override</th></tr></thead>
                <tbody>
                @forelse($machine->stocks as $stock)
                    <tr>
                        <td data-label="Item" class="md:font-bold md:text-white">{{ $stock->product->name }}</td>
                        <td data-label="Current stock">{{ $stock->quantity }} / {{ $stock->capacity }}</td>
                        <td data-label="Effective threshold">{{ $stock->item_threshold ?? $machine->threshold ?? $settings->default_low_stock_threshold }}</td>
                        <td data-label="Item override"><input class="field w-28" type="number" min="0" max="{{ $stock->capacity }}" name="stocks[{{ $stock->id }}][item_threshold]" value="{{ old('stocks.'.$stock->id.'.item_threshold', $stock->item_threshold) }}" placeholder="Inherit" aria-label="Item override for {{ $stock->product->name }}" @disabled(! $canEdit)>@error('stocks.'.$stock->id.'.item_threshold')<small class="block text-red-400">{{ $message }}</small>@enderror</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="cell-empty">No products assigned to this machine.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    @empty
        <div class="panel p-10 text-center text-zinc-500">Add a vending machine and assign products to configure thresholds.</div>
    @endforelse
    </div>

    <div class="sticky bottom-0 -mx-4 mt-6 flex justify-end gap-2 border-t border-ink-500 bg-ink-950/95 px-4 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:static lg:mx-0 lg:border-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
        <a class="btn btn-dark" href="{{ route('low-stock.index') }}">Cancel</a>
        @if($canEdit)<button class="btn btn-pink">Save changes</button>@endif
    </div>
@if($canEdit)</form>@endif
@endsection
