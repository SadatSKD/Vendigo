@extends('layouts.app')
@section('title', 'Machines')
@section('breadcrumb', 'MACHINES')
@section('content')
<x-v.page-header eyebrow="Fleet management" title="Vending Machines" subtitle="Manage machines and the stock items tracked at each location.">
    @if(Auth::user()->isManager())<x-slot:actions><a class="btn btn-lime" href="{{ route('machines.create') }}">+ Add machine</a></x-slot:actions>
    @endif
</x-v.page-header>
<div class="panel">
    <table class="rtable">
        <thead><tr><th>Machine</th><th>Location</th><th>Model</th><th>Items tracked</th><th>Low stock</th><th>Last report</th></tr></thead>
        <tbody>
        @forelse($machines as $machine)
            <tr>
                <td data-label="Machine"><span class="text-right md:text-left"><strong class="block font-black text-white">{{ $machine->code }}</strong><small class="block text-[10px] text-zinc-500">{{ $machine->name }}</small></span></td>
                <td data-label="Location" class="md:whitespace-normal"><span class="text-right md:text-left">{{ $machine->location }}</span></td>
                <td data-label="Model">{{ $machine->model ?: '—' }}</td>
                <td data-label="Items tracked">{{ $machine->stocks_count }}</td>
                <td data-label="Low stock"><x-v.pill :tone="$machine->low_count ? 'warning' : 'good'">{{ $machine->low_count }} {{ Str::plural('item', $machine->low_count) }}</x-v.pill></td>
                <td data-label="Last report">{{ $machine->last_reported_at?->diffForHumans() ?? 'Not reported' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="cell-empty">No machines have been added yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($machines->hasPages())<div class="border-t border-ink-500 p-4">{{ $machines->links() }}</div>@endif
</div>
@endsection
