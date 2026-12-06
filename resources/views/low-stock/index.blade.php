@extends('layouts.app')
@section('title', 'Low Stock Alerts')
@section('breadcrumb', 'LOW STOCK ALERT')
@section('content')
@php($manager = Auth::user()->isManager())

<x-v.page-header eyebrow="Inventory monitoring" title="Low Stock Alerts" subtitle="Items that have fallen at or below their configured threshold.">
    @if($manager)
        <x-slot:actions>
            <a class="btn btn-dark" href="{{ route('low-stock.thresholds') }}">Threshold settings</a>
            <form method="POST" action="{{ route('replenishments.generate') }}">@csrf<button class="btn btn-purple">Generate replenishment tasks</button></form>
        </x-slot:actions>
    @endif
</x-v.page-header>

<x-v.stats>
    <x-v.stat label="Active alerts" :value="$counts['active']" tone="text-brand-red" />
    <x-v.stat label="Out of stock" :value="$counts['out']" tone="text-brand-orange" />
    <x-v.stat label="Machines affected" :value="$counts['machines']" />
    <x-v.stat label="Resolved" :value="$counts['resolved']" tone="text-brand-green" />
</x-v.stats>

<form method="GET" class="mb-4 grid grid-cols-1 gap-2 xs:grid-cols-2 md:grid-cols-4 xl:grid-cols-[minmax(14rem,2fr)_repeat(3,minmax(0,1fr))_auto]">
    <input class="field xs:col-span-2 md:col-span-4 xl:col-span-1" name="q" value="{{ request('q') }}" placeholder="Search machine or item…" aria-label="Search">
    <select class="field" name="status" aria-label="Status">
        <option value="">All statuses</option>
        @foreach(['active' => 'Active', 'acknowledged' => 'Acknowledged', 'resolved' => 'Resolved'] as $v => $label)
            <option value="{{ $v }}" @selected(request('status') === $v)>{{ $label }}</option>
        @endforeach
    </select>
    <select class="field" name="severity" aria-label="Severity">
        <option value="">All severity</option>
        <option value="low" @selected(request('severity') === 'low')>Low</option>
        <option value="out_of_stock" @selected(request('severity') === 'out_of_stock')>Out of stock</option>
    </select>
    <select class="field" name="machine" aria-label="Machine">
        <option value="">All machines</option>
        @foreach($machines as $machine)
            <option value="{{ $machine->id }}" @selected((string) request('machine') === (string) $machine->id)>{{ $machine->code }}</option>
        @endforeach
    </select>
    <div class="flex gap-2 xs:col-span-2 md:col-span-4 xl:col-span-1">
        <button class="btn btn-lime flex-1">Filter</button>
        <a class="btn btn-dark flex-1" href="{{ route('low-stock.index') }}">Reset</a>
    </div>
</form>

<div class="panel">
    <table class="rtable">
        <thead><tr><th>Machine</th><th>Item</th><th>Quantity / threshold</th><th>Severity</th><th>Triggered</th><th>Status</th>@if($manager)<th>Action</th>@endif</tr></thead>
        <tbody>
        @forelse($alerts as $alert)
            <tr>
                <td data-label="Machine"><span class="text-right md:text-left"><strong class="block font-black text-white">{{ $alert->machine->code }}</strong><small class="block text-[10px] text-zinc-500">{{ $alert->machine->name }}</small></span></td>
                <td data-label="Item"><span class="flex items-center justify-end gap-2 text-right md:justify-start md:text-left">@if($alert->product->image_url)<img src="{{ $alert->product->image_url }}" alt="" class="h-10 w-10 rounded-lg bg-zinc-100 object-contain p-1" loading="lazy">@else<span class="flex h-10 w-10 items-center justify-center rounded-lg bg-ink-500"><x-v.icon name="products" class="h-5 w-5" /></span>@endif<span>{{ $alert->product->name }}</span></span></td>
                <td data-label="Quantity / threshold"><span><strong class="text-white">{{ $alert->quantity_at_trigger }}</strong> / {{ $alert->threshold_at_trigger }}</span></td>
                <td data-label="Severity"><x-v.pill :tone="$alert->severity === 'out_of_stock' ? 'danger' : 'warning'">{{ $alert->severity === 'out_of_stock' ? 'Out of stock' : 'Low' }}</x-v.pill></td>
                <td data-label="Triggered">{{ $alert->triggered_at->format('M d, H:i') }}</td>
                <td data-label="Status"><x-v.pill :tone="$alert->status === 'resolved' ? 'good' : ($alert->status === 'acknowledged' ? 'info' : 'warning')">{{ $alert->status }}</x-v.pill></td>
                @if($manager)
                    <td data-label="Action">
                        @if($alert->status === 'active')
                            <form method="POST" action="{{ route('low-stock.acknowledge', $alert) }}">@csrf<button class="btn btn-sm btn-lime">Acknowledge</button></form>
                        @else
                            <span class="text-zinc-600">—</span>
                        @endif
                    </td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ $manager ? 7 : 6 }}" class="cell-empty">No alerts match these filters.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($alerts->hasPages())<div class="border-t border-ink-500 p-4">{{ $alerts->links() }}</div>@endif
</div>
@endsection
