@extends('layouts.app')
@section('title', $machine->code)
@section('breadcrumb', 'MACHINES / '.$machine->code)
@section('content')
@php($tone = ['normal' => 'good', 'offline' => 'info', 'out_of_stock' => 'danger', 'needs_restocking' => 'warning'][$machine->status])
@php($mapKey = config('services.google_maps.browser_key'))
<x-v.page-header eyebrow="Machine detail" :title="$machine->code.' · '.$machine->name" :subtitle="$machine->location">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('machines.index') }}">Machines</a>@if(Auth::user()->isManager())<a class="btn btn-dark" href="{{ route('machines.edit', $machine) }}">Edit details</a><a class="btn btn-lime" href="{{ route('low-stock.index', ['machine' => $machine->id]) }}">Stock alerts</a>@endif @if(Auth::user()->role === 'admin')<a class="btn btn-dark" href="{{ route('machines.credentials.index', $machine) }}">Machine API</a>@endif</x-slot:actions>
</x-v.page-header>

<div class="mb-4 text-sm"><x-v.pill :tone="$machine->is_active ? 'good' : 'warning'">{{ $machine->lifecycleLabel() }}</x-v.pill></div>
@if(Auth::user()->role === 'admin' && $machine->is_active)
    <details class="panel mb-5 p-4 text-sm"><summary class="cursor-pointer font-bold text-red-300">Deactivate machine</summary>
        <p class="mt-3 text-zinc-300">{{ $pendingTaskCount }} pending restock task(s) will be cancelled and {{ $openAlertCount }} open alert(s) resolved. Completed history remains.</p>
        <form method="POST" action="{{ route('machines.deactivate', $machine) }}" class="mt-3 grid gap-3">
            @csrf
            <label class="field-label">Reason<input class="field" name="reason" minlength="8" maxlength="450" required placeholder="Why is this machine being taken out of service?"></label>
            <label class="text-zinc-300"><input type="checkbox" name="confirmation" value="1" required> I understand that pending stops will be cancelled.</label>
            <button class="btn btn-dark w-fit">Confirm deactivation</button>
        </form>
    </details>
@elseif(Auth::user()->role === 'admin' && $machine->deactivated_at)
    <form method="POST" action="{{ route('machines.reactivate', $machine) }}" class="panel mb-5 grid gap-3 p-4 text-sm">
        @csrf
        <p class="text-zinc-300">Last deactivated {{ $machine->deactivated_at->diffForHumans() }}. Check the address, initial stock, and reporting setup before restoring it. Cancelled stops stay cancelled.</p>
        <label><input type="checkbox" name="setup_confirmed" value="1" required> I checked the machine setup and destination.</label>
        <button class="btn btn-lime w-fit">Reactivate machine</button>
    </form>
@endif

@if(!$machine->is_active)
    <div class="flash flash-error">This machine is {{ strtolower($machine->lifecycleLabel()) }} and is not part of the live fleet.</div>
    @if(Auth::user()->role === 'admin' && $machine->placementApplication && $machine->deactivated_at === null)
        <form method="POST" action="{{ route('machines.activate', $machine) }}" class="panel mb-5 flex flex-wrap items-center gap-3 p-4 text-sm">
            @csrf
            <label class="flex items-start gap-2 text-zinc-300"><input type="checkbox" name="activation_confirmed" value="1" required> I checked the machine entrance, initial stock, and reporting setup.</label>
            <button class="btn btn-lime">Activate machine</button>
        </form>
    @endif
@endif
<div class="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(17rem,1fr)]">
    <section>
        <div class="panel p-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex items-center gap-4">@if($machine->image_url)<img src="{{ $machine->image_url }}" alt="{{ $machine->name }}" class="h-20 w-20 rounded-xl object-cover">@else<span class="flex h-20 w-20 items-center justify-center rounded-xl bg-ink-500 text-brand-orange"><x-v.icon name="machine" class="h-9 w-9" /></span>@endif<div><h2 class="text-lg font-black text-white">{{ $machine->name }}</h2><p class="text-xs text-zinc-400">{{ $machine->model ?: 'Model not recorded' }}</p></div></div>
                <x-v.pill :tone="$tone">{{ \App\Services\FleetSnapshotService::LABELS[$machine->status] }}</x-v.pill>
            </div>
            <dl class="mt-5 grid gap-3 border-t border-ink-500 pt-4 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-zinc-500">Last report</dt><dd class="text-white">{{ $machine->last_reported_at?->format('j M Y, H:i T') ?? 'Never reported' }}</dd></div>
                <div><dt class="text-xs text-zinc-500">Site contact</dt><dd class="text-white">{{ $machine->contact_person ?: 'Not recorded' }}</dd></div>
                <div><dt class="text-xs text-zinc-500">Low items</dt><dd class="text-white">{{ $machine->low_count }}</dd></div>
                <div><dt class="text-xs text-zinc-500">Empty items</dt><dd class="text-white">{{ $machine->out_count }}</dd></div>
            </dl>
            <a class="text-link mt-4 inline-block" href="{{ $machine->directionsUrl() }}" target="_blank" rel="noopener noreferrer">Navigate to machine ↗</a>
            @if(Auth::user()->isManager())
                <form method="POST" action="{{ route('machines.location.update', $machine) }}" data-machine-location-form class="mt-5 grid gap-3 border-t border-ink-500 pt-4 sm:grid-cols-2">
                    @csrf @method('PATCH')
                    <h3 class="text-sm font-black text-white sm:col-span-2">Navigation destination</h3>
                    <label class="field-label sm:col-span-2">Written address<input class="field" name="location" value="{{ old('location', $machine->location) }}" required></label>
                    <label class="field-label">Verified latitude<input class="field" type="number" step="any" min="-90" max="90" name="latitude" value="{{ old('latitude', $machine->latitude) }}" placeholder="Optional"></label>
                    <label class="field-label">Verified longitude<input class="field" type="number" step="any" min="-180" max="180" name="longitude" value="{{ old('longitude', $machine->longitude) }}" placeholder="Optional"></label>
                    @if($machine->latitude !== null && $machine->longitude !== null)
                        <fieldset class="rounded-xl border border-ink-500 p-3 text-xs text-zinc-300 sm:col-span-2">
                            <legend class="px-1 font-bold">If you change the address, what should happen to the saved pin?</legend>
                            <div class="mt-2 flex flex-wrap gap-4">
                                <label><input type="radio" name="pin_decision" value="keep" @checked(old('pin_decision') === 'keep')> Keep checked pin</label>
                                <label><input type="radio" name="pin_decision" value="move" @checked(old('pin_decision') === 'move')> Move pin</label>
                                <label><input type="radio" name="pin_decision" value="clear" @checked(old('pin_decision') === 'clear')> Clear pin</label>
                            </div>
                            @error('pin_decision')<p class="mt-2 text-red-400">{{ $message }}</p>@enderror
                        </fieldset>
                    @endif
                    <p class="text-xs text-zinc-400 sm:col-span-2">Enter both coordinates only after checking the actual machine entrance. Blank coordinates use the written address.</p>
                    <button class="btn btn-lime min-h-11 sm:col-span-2">Save destination</button>
                </form>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3"><x-v.section title="Slots & stock" subtitle="Current quantity in this machine" /><div class="mb-3 flex gap-2"><a class="btn btn-dark" href="{{ route('machines.stock.history', $machine) }}">Stock history</a>@if(Auth::user()->isManager())<a class="btn btn-lime" href="{{ route('machines.stock.edit', $machine) }}">Update stock</a>@endif</div></div>
        <form method="GET" action="{{ route('machines.show', $machine) }}" class="mb-3 flex gap-2"><label class="sr-only" for="slot-search">Search product</label><input id="slot-search" class="field flex-1" name="q" value="{{ $slotSearch }}" placeholder="Search product"><button class="btn btn-lime">Search</button>@if($slotSearch !== '')<a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Clear</a>@endif</form>
        <div class="panel"><table class="rtable"><thead><tr><th>Product</th><th>Quantity</th><th>Capacity</th><th>Threshold</th><th>Level</th><th>Last entry</th></tr></thead><tbody>
            @forelse($stocks as $stock)
                @php($threshold = $stock->item_threshold ?? $machine->threshold ?? \App\Models\VendigoSetting::defaultThreshold())
                <tr><td data-label="Product" class="md:font-bold md:text-white"><span class="flex items-center justify-end gap-2 text-right md:justify-start md:text-left">@if($stock->product->image_url)<img src="{{ $stock->product->image_url }}" alt="" class="h-10 w-10 rounded-lg bg-zinc-100 object-contain p-1" loading="lazy">@else<span class="flex h-10 w-10 items-center justify-center rounded-lg bg-ink-500"><x-v.icon name="products" class="h-5 w-5" /></span>@endif<span>{{ $stock->product->name }}</span></span></td><td data-label="Quantity">{{ $stock->quantity }}</td><td data-label="Capacity">{{ $stock->capacity }}</td><td data-label="Threshold">{{ $threshold }}</td><td data-label="Level"><x-v.pill :tone="$stock->quantity === 0 ? 'danger' : ($stock->quantity <= $threshold ? 'warning' : 'good')">{{ $stock->quantity === 0 ? 'Empty' : ($stock->quantity <= $threshold ? 'Low' : 'Healthy') }}</x-v.pill></td><td data-label="Last entry" class="text-xs">{{ $lastStockEntries->get($stock->id)?->received_at?->timezone('Asia/Dhaka')->format('j M, g:i A') ?? 'Not recorded' }}</td></tr>
            @empty
                <tr><td colspan="6" class="cell-empty">{{ $slotSearch !== '' ? 'No products match the search.' : 'No stock is tracked for this machine yet.' }}</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="min-w-0">
        @if($machine->lifecycleEvents->isNotEmpty())
            <x-v.section title="Lifecycle history" subtitle="Recorded changes to active service" />
            <div class="panel mb-5 divide-y divide-ink-500 text-xs">
                @foreach($machine->lifecycleEvents->sortByDesc('created_at') as $event)
                    <div class="p-3"><strong class="text-white">{{ ucfirst($event->action) }}</strong> · {{ $event->created_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} · {{ $event->actor?->name ?? 'Former staff' }}
                        @if($event->reason)<p class="mt-1 text-zinc-300">{{ $event->reason }}</p>@endif
                    </div>
                @endforeach
            </div>
        @endif
        <x-v.section title="Location preview" subtitle="Check the machine destination before sending a worker" />
        <div class="panel mb-5 p-4">
            @if($mapKey)
                <div data-machine-map
                     data-map-key="{{ $mapKey }}"
                     data-machine-name="{{ $machine->name }}"
                     data-address="{{ $machine->location }}"
                     data-latitude="{{ $machine->latitude }}"
                     data-longitude="{{ $machine->longitude }}"
                     class="relative overflow-hidden rounded-xl bg-ink-600">
                    <div data-map-canvas class="h-64 w-full sm:h-72 xl:h-80" role="region" aria-label="Map preview for {{ $machine->name }}"></div>
                    <div data-map-loading class="absolute inset-0 flex items-center justify-center bg-ink-600 text-xs text-zinc-300">Loading map preview…</div>
                </div>
                <p class="mt-3 text-xs text-zinc-300" data-map-status role="status">
                    @if($machine->latitude !== null && $machine->longitude !== null)
                        Verified machine pin. Use Navigate for turn-by-turn directions.
                    @else
                        Area overview only. This machine has no verified pin.@if(Auth::user()->isManager()) Click the map to choose its entrance, then save the destination.@endif
                    @endif
                </p>
            @else
                <div class="flex h-64 items-center justify-center rounded-xl bg-ink-600 px-5 text-center text-sm text-zinc-300">Map preview is unavailable until a Google Maps browser key is configured.</div>
            @endif
            <a class="btn btn-lime mt-4 w-full min-h-11" href="{{ $machine->directionsUrl() }}" target="_blank" rel="noopener noreferrer">Navigate to machine ↗</a>
        </div>

        <x-v.section title="Recent restock work" subtitle="Tasks for this machine" />
        <div class="panel divide-y divide-ink-500">
            @forelse($recentTasks as $task)
                <a class="block p-4 hover:bg-ink-500" href="{{ route('replenishments.show', $task) }}"><strong class="block text-sm text-white">{{ $task->reference }}</strong><span class="text-xs text-zinc-400">{{ ucfirst($task->status) }} · {{ $task->assignee?->name ?? 'Unassigned' }} · {{ $task->created_at->diffForHumans() }}</span></a>
            @empty
                <p class="p-5 text-sm text-zinc-400">No visible restock tasks for this machine.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
