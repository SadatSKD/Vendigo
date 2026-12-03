@extends('layouts.app')
@section('title', 'Add Machine')
@section('breadcrumb', 'MACHINES / ADD MACHINE')
@section('content')
<x-v.page-header eyebrow="Fleet management" title="Add vending machine" subtitle="Create a machine and optionally initialize the items currently loaded in it.">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('machines.index') }}">Cancel</a></x-slot:actions>
</x-v.page-header>

<form method="POST" action="{{ route('machines.store') }}" class="panel">
    @csrf
    <div class="grid gap-4 p-4 sm:grid-cols-2 sm:p-6">
        <label class="field-label">Machine ID / Code<input class="field" name="code" value="{{ old('code') }}" placeholder="VM-001" required></label>
        <label class="field-label">Machine name<input class="field" name="name" value="{{ old('name') }}" placeholder="BRAC University" required></label>
        <label class="field-label sm:col-span-2">Location<input class="field" name="location" value="{{ old('location') }}" placeholder="Merul Badda, Dhaka" required></label>
        <label class="field-label">Model<input class="field" name="model" value="{{ old('model') }}" placeholder="VendPro X2"></label>
        <label class="field-label">Contact person<input class="field" name="contact_person" value="{{ old('contact_person') }}" placeholder="Site contact"></label>
        <label class="field-label">Machine threshold<input class="field" type="number" min="0" name="threshold" value="{{ old('threshold') }}" placeholder="Use merchant default"></label>
    </div>

    <div class="border-t border-ink-500 p-4 sm:p-6">
        <h2 class="text-sm font-black uppercase italic">Initial machine stock</h2>
        <p class="mt-1 text-[11px] text-zinc-500">Set each product's current quantity and capacity.</p>
    </div>
    <table class="rtable">
        <thead><tr><th>Product</th><th>Current quantity</th><th>Capacity</th></tr></thead>
        <tbody>
        @forelse($products as $product)
            <tr>
                <td data-label="Product" class="md:font-bold md:text-white">{{ $product->name }}</td>
                <td data-label="Current quantity"><input class="field w-28" type="number" inputmode="numeric" min="0" name="stocks[{{ $product->id }}][quantity]" value="{{ old('stocks.'.$product->id.'.quantity', 0) }}" aria-label="Current quantity of {{ $product->name }}"></td>
                <td data-label="Capacity"><input class="field w-28" type="number" inputmode="numeric" min="1" name="stocks[{{ $product->id }}][capacity]" value="{{ old('stocks.'.$product->id.'.capacity', 20) }}" aria-label="Capacity of {{ $product->name }}"></td>
            </tr>
        @empty
            <tr><td colspan="3" class="cell-empty">Add products first from Stock Entry.</td></tr>
        @endforelse
        </tbody>
    </table>

    <div class="flex justify-end gap-2 border-t border-ink-500 p-4 sm:p-6">
        <a class="btn btn-dark" href="{{ route('machines.index') }}">Cancel</a>
        <button class="btn btn-lime">Save machine</button>
    </div>
</form>
@endsection
