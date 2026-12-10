@extends('layouts.app')
@section('title', 'Stock alert history')
@section('breadcrumb', 'STOCK & ALERTS / HISTORY')
@section('content')
<x-v.page-header eyebrow="Stock incident" :title="$alert->machine->code.' · '.$alert->product->name" :subtitle="'Opened '.$alert->triggered_at->timezone('Asia/Dhaka')->format('j M Y, g:i A').' BD time'">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('low-stock.index', ['machine' => $alert->vending_machine_id]) }}">Machine alerts</a><a class="btn btn-lime" href="{{ route('machines.show', $alert->machine) }}">Machine detail</a></x-slot:actions>
</x-v.page-header>

<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(18rem,0.8fr)]">
    <section class="panel p-5">
        <h2 class="text-base font-black text-white">Incident</h2>
        <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-zinc-500">Status</dt><dd class="capitalize text-white">{{ $alert->status }}</dd></div>
            <div><dt class="text-zinc-500">Severity</dt><dd class="text-white">{{ $alert->severity === 'out_of_stock' ? 'Out of stock' : 'Low stock' }}</dd></div>
            <div><dt class="text-zinc-500">At trigger</dt><dd class="text-white">{{ $alert->quantity_at_trigger }} units / threshold {{ $alert->threshold_at_trigger }}</dd></div>
            <div><dt class="text-zinc-500">Latest check</dt><dd class="text-white">{{ $alert->current_quantity ?? $alert->quantity_at_trigger }} units / threshold {{ $alert->current_threshold ?? $alert->threshold_at_trigger }}</dd></div>
            <div><dt class="text-zinc-500">Last reconciled</dt><dd class="text-white">{{ $alert->last_checked_at?->timezone('Asia/Dhaka')->format('j M Y, g:i A') ?? 'Not recorded' }}</dd></div>
            @if($alert->acknowledged_at)<div><dt class="text-zinc-500">Acknowledged</dt><dd class="text-white">{{ $alert->acknowledger?->name ?? 'Former staff member' }} · {{ $alert->acknowledged_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }}</dd></div>@endif
            @if($alert->resolved_at)<div><dt class="text-zinc-500">Resolved</dt><dd class="text-white">{{ $alert->resolved_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} · {{ str_replace('_', ' ', $alert->resolution_reason ?? 'stock updated') }}</dd></div>@endif
        </dl>
        @if($alert->status === 'active')<form method="POST" action="{{ route('low-stock.acknowledge', $alert) }}" class="mt-6">@csrf<button class="btn btn-lime">Acknowledge alert</button></form>@endif
    </section>

    <aside class="panel p-5"><h2 class="text-base font-black text-white">Activity</h2>
        <ol class="mt-4 space-y-4">
            @forelse($alert->events->sortByDesc('created_at') as $event)
                <li class="border-l-2 border-brand-lime pl-4"><strong class="block text-sm capitalize text-white">{{ str_replace('_', ' ', $event->action) }}</strong><p class="mt-1 text-xs text-zinc-300">{{ $event->quantity }} units / threshold {{ $event->threshold }} · {{ $event->to_status }}</p>@if($event->reason)<p class="mt-1 text-xs text-zinc-400">{{ str_replace('_', ' ', $event->reason) }}</p>@endif<p class="mt-1 text-xs text-zinc-500">{{ $event->actor?->name ?? 'System' }} · {{ $event->created_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} BD</p></li>
            @empty
                <li class="text-sm text-zinc-400">This incident predates activity tracking.</li>
            @endforelse
        </ol>
    </aside>
</div>
@endsection
