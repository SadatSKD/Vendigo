@extends('layouts.app')
@section('title', 'Stock history')
@section('breadcrumb', 'MACHINES / '.$machine->code.' / STOCK HISTORY')
@section('content')
<x-v.page-header eyebrow="Stock audit" title="Stock history" :subtitle="$machine->code.' · '.$machine->name">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Back to machine</a>@if(Auth::user()->isManager())<a class="btn btn-lime" href="{{ route('machines.stock.edit', $machine) }}">Update stock</a>@endif</x-slot:actions>
</x-v.page-header>
<form method="GET" class="panel mb-5 grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-6">
    <label class="field-label xl:col-span-2">Search product<input class="field" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Product name"></label>
    <label class="field-label">Source<select class="field" name="source"><option value="">All sources</option>@foreach(['initial' => 'Initial', 'manual' => 'Manual', 'device' => 'Machine API', 'replenishment' => 'Replenishment', 'baseline_import' => 'Starting balance'] as $value => $label)<option value="{{ $value }}" @selected(($filters['source'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label class="field-label">Staff member<select class="field" name="actor"><option value="">Anyone</option>@foreach($actors as $actor)<option value="{{ $actor->id }}" @selected(($filters['actor'] ?? '') == $actor->id)>{{ $actor->name }}</option>@endforeach</select></label>
    <label class="field-label">From<input class="field" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
    <label class="field-label">To<input class="field" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
    <div class="flex gap-2 xl:col-span-6"><button class="btn btn-lime">Search</button><a class="btn btn-dark" href="{{ route('machines.stock.history', $machine) }}">Clear</a></div>
</form>
<div class="panel overflow-x-auto"><table class="rtable"><thead><tr><th>Time (BD)</th><th>Product</th><th>Source</th><th>Before</th><th>After</th><th>Change</th><th>By / reason</th></tr></thead><tbody>
    @forelse($entries as $entry)
        <tr><td data-label="Time (BD)">{{ $entry->received_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }}</td><td data-label="Product" class="font-bold text-white">{{ $entry->product_name }}</td><td data-label="Source">{{ str_replace('_', ' ', ucfirst($entry->source)) }}</td><td data-label="Before">{{ $entry->quantity_before ?? '—' }}</td><td data-label="After">{{ $entry->quantity_after }}</td><td data-label="Change">{{ $entry->delta === null ? '—' : (($entry->delta > 0 ? '+' : '').$entry->delta) }}</td><td data-label="By / reason">{{ $entry->actor?->name ?? ($entry->source === 'device' ? 'Machine' : 'System') }}@if($entry->reason)<span class="block text-xs text-zinc-400">{{ $entry->reason }}</span>@endif</td></tr>
    @empty<tr><td colspan="7" class="cell-empty">No stock entries match these filters.</td></tr>@endforelse
</tbody></table></div>
<div class="mt-4">{{ $entries->links() }}</div>
@endsection
