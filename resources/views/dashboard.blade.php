@extends('layouts.app')
@section('title', 'Machine Status Dashboard')
@section('breadcrumb', 'DASHBOARD')
@section('content')
@php
    $manager = Auth::user()->isManager();
    $admin = Auth::user()->role === 'admin';
@endphp

<x-v.page-header eyebrow="Live overview · Operations" title="Machine Status Dashboard" subtitle="Monitor stock levels and low-stock activity across your vending fleet.">
    @if($manager)<x-slot:actions><a class="btn btn-lime" href="{{ route('machines.create') }}">+ Add machine</a></x-slot:actions>
    @endif
</x-v.page-header>

<x-v.stats>
    <x-v.stat label="Total machines" :value="$machineCount" />
    <x-v.stat label="Active alerts" :value="$activeAlerts" tone="text-brand-red" />
    <x-v.stat label="Out of stock" :value="$outOfStock" tone="text-brand-orange" />
    <x-v.stat label="Products" :value="$products->total()" />
</x-v.stats>

<x-v.section title="Low-stock attention required" subtitle="Open alerts, worst first">
    <x-slot:actions>
        <a class="btn btn-dark" href="{{ route('low-stock.index') }}">View all alerts</a>
        @if($manager)<form method="POST" action="{{ route('replenishments.generate') }}">@csrf<button class="btn btn-purple">Generate tasks</button></form>@endif
    </x-slot:actions>
</x-v.section>
<div class="panel">
    <table class="rtable">
        <thead><tr><th>Machine</th><th>Item</th><th>Quantity / threshold</th><th>Severity</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($alerts as $alert)
            <tr>
                <td data-label="Machine"><span class="text-right md:text-left"><strong class="block font-black text-white">{{ $alert->machine->code }}</strong><small class="block text-[10px] text-zinc-500">{{ $alert->machine->name }}</small></span></td>
                <td data-label="Item">{{ $alert->product->name }}</td>
                <td data-label="Quantity / threshold"><span><strong class="text-white">{{ $alert->quantity_at_trigger }}</strong> / {{ $alert->threshold_at_trigger }}</span></td>
                <td data-label="Severity"><x-v.pill :tone="$alert->severity === 'out_of_stock' ? 'danger' : 'warning'">{{ $alert->severity === 'out_of_stock' ? 'Out of stock' : 'Low' }}</x-v.pill></td>
                <td data-label="Status"><x-v.pill :tone="$alert->status === 'acknowledged' ? 'info' : 'warning'">{{ $alert->status }}</x-v.pill></td>
            </tr>
        @empty
            <tr><td colspan="5" class="cell-empty">All machines are stocked above their thresholds.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<x-v.section title="Vending machines" subtitle="Current stock status by machine">
    <x-slot:actions><a class="text-link" href="{{ route('machines.index') }}">Manage machines →</a></x-slot:actions>
</x-v.section>
<div class="grid grid-cols-1 gap-3 md:grid-cols-2 2xl:grid-cols-3">
@forelse($machines as $machine)
    <article class="rounded-2xl border border-ink-500 bg-ink-600 p-4">
        <div class="flex items-start justify-between gap-3">
            <strong class="min-w-0 text-xs font-black uppercase">{{ $machine->code }} · {{ $machine->name }}</strong>
            @if($machine->out_count)
                <x-v.pill tone="danger">Out of stock</x-v.pill>
            @elseif($machine->low_count)
                <x-v.pill tone="warning">Needs restocking</x-v.pill>
            @else
                <x-v.pill tone="good">Normal</x-v.pill>
            @endif
        </div>
        <p class="mt-2 text-[11px] text-zinc-500">{{ $machine->location }}</p>
        <div class="mt-3 flex justify-between border-t border-ink-400 pt-3 text-[11px] text-zinc-400">
            <span>{{ $machine->stocks->count() }} items tracked</span><span>{{ $machine->low_count }} low stock</span>
        </div>
    </article>
@empty
    <div class="panel p-10 text-center text-zinc-500 md:col-span-2 2xl:col-span-3">No machines yet. @if($manager)<a class="text-link" href="{{ route('machines.create') }}">Add your first machine →</a>@endif</div>
@endforelse
</div>

<x-v.section title="Product inventory" subtitle="Global product stock">
    @if($admin)<x-slot:actions><a href="{{ route('low-stock.thresholds') }}" class="text-link">Threshold settings →</a></x-slot:actions>
    @endif
</x-v.section>
<div class="panel">
    <table class="rtable">
        <thead><tr><th>Product</th><th>Price</th><th>Global stock</th><th>Inventory status</th><th>Action</th></tr></thead>
        <tbody>
        @forelse($products as $product)
            <tr>
                <td data-label="Product" class="md:font-bold md:text-white">{{ $product->name }}</td>
                <td data-label="Price">৳{{ number_format($product->price, 2) }}</td>
                <td data-label="Global stock">{{ $product->quantity_available }}</td>
                <td data-label="Status"><x-v.pill :tone="$product->quantity_available <= 0 ? 'danger' : ($product->quantity_available <= 10 ? 'warning' : 'good')">{{ $product->quantity_available <= 0 ? 'Out of stock' : ($product->quantity_available <= 10 ? 'Low stock' : 'In stock') }}</x-v.pill></td>
                <td data-label="Action">
                    @if($admin)<a class="text-link" href="{{ route('products.index') }}">Manage</a>
                    @elseif(!$manager)<a class="btn btn-sm btn-lime" href="{{ route('products.purchaseView', $product->id) }}">Purchase</a>
                    @else<span class="text-zinc-600">—</span>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="cell-empty">No products have been added yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($products->hasPages())<div class="border-t border-ink-500 p-4">{{ $products->links() }}</div>@endif
</div>
@endsection
