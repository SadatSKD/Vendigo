@extends('layouts.app')
@section('title', 'Machines')
@section('breadcrumb', 'MACHINES')
@section('content')
<x-v.page-header eyebrow="Fleet management" title="Vending Machines" subtitle="Manage machines and the stock items tracked at each location.">
    @if(Auth::user()->isManager())<x-slot:actions><a class="btn btn-lime" href="{{ route('machines.create') }}">+ Add machine</a></x-slot:actions>
    @endif
</x-v.page-header>
<form method="GET" action="{{ route('machines.index') }}" class="mb-4 flex flex-col gap-2 sm:flex-row">
    <label class="sr-only" for="machine-search">Search machine code, name or location</label>
    <input id="machine-search" class="field flex-1" name="q" value="{{ $search }}" placeholder="Search code, name or location">
    <label class="sr-only" for="machine-status">Machine status</label>
    <select id="machine-status" name="status" class="field sm:w-52">
        @foreach(['active' => 'Active', 'awaiting_activation' => 'Awaiting activation', 'deactivated' => 'Deactivated', 'inactive_review' => 'Inactive - needs review', 'all' => 'All statuses'] as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <button class="btn btn-lime">Search</button>
    @if($search !== '')<a class="btn btn-dark" href="{{ route('machines.index') }}">Clear</a>@endif
</form>
<div class="panel">
    <table class="rtable">
        <thead><tr><th>Machine</th><th>Location</th><th>Model / contact</th><th>Lifecycle</th><th>Items tracked</th><th>Low stock</th><th>Last report</th><th>Action</th></tr></thead>
        <tbody>
        @forelse($machines as $machine)
            <tr>
                <td data-label="Machine"><span class="flex items-center justify-end gap-3 md:justify-start">@if($machine->image_url)<img src="{{ $machine->image_url }}" alt="{{ $machine->name }}" class="h-12 w-12 rounded-lg object-cover" loading="lazy">@else<span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-ink-500 text-brand-orange"><x-v.icon name="machine" class="h-6 w-6" /></span>@endif<a href="{{ route('machines.show', $machine) }}" class="text-right md:text-left hover:text-brand-lime"><strong class="block font-black text-white">{{ $machine->code }}</strong><small class="block text-[10px] text-zinc-500">{{ $machine->name }}</small></a></span>
                    @if(Auth::user()->isManager())
                        <details class="mt-2 text-left text-xs"><summary class="cursor-pointer text-brand-lime">Manage image</summary>
                            <form method="POST" action="{{ route('machines.image.update', $machine) }}" enctype="multipart/form-data" class="mt-2 grid gap-2">
                                @csrf @method('PATCH')
                                <input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-label="New image for {{ $machine->name }}" class="max-w-44 text-xs">
                                @if($machine->image_url)<label class="flex items-center gap-1"><input type="checkbox" name="remove_image" value="1"> Remove image</label>@endif
                                <button class="btn btn-dark w-fit" type="submit">Save image</button>
                            </form>
                        </details>
                    @endif
                </td>
                <td data-label="Location" class="md:whitespace-normal"><span class="text-right md:text-left">{{ $machine->location }}</span></td>
                <td data-label="Model / contact">{{ $machine->model ?: '—' }}<small class="block text-zinc-500">{{ $machine->contact_person ?: 'No contact' }}</small></td>
                <td data-label="Lifecycle"><x-v.pill :tone="$machine->is_active ? 'good' : 'warning'">{{ $machine->lifecycleLabel() }}</x-v.pill></td>
                <td data-label="Items tracked">{{ $machine->stocks_count }}</td>
                <td data-label="Low stock"><x-v.pill :tone="$machine->low_count ? 'warning' : 'good'">{{ $machine->low_count }} {{ Str::plural('item', $machine->low_count) }}</x-v.pill></td>
                <td data-label="Last report">{{ $machine->last_reported_at?->diffForHumans() ?? 'Not reported' }}</td>
                <td data-label="Action">@if(Auth::user()->isManager())<a class="text-link" href="{{ route('machines.edit', $machine) }}">Edit</a>@else<a class="text-link" href="{{ route('machines.show', $machine) }}">View</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="8" class="cell-empty">No machines match these filters.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if($machines->hasPages())<div class="border-t border-ink-500 p-4">{{ $machines->links() }}</div>@endif
</div>
@endsection
