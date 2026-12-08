@extends('layouts.app')
@section('title', 'Placement Requests')
@section('breadcrumb', 'PLACEMENT REQUESTS')
@section('content')
<x-v.page-header eyebrow="Operations" title="Placement requests" subtitle="Review proposed sites before a machine joins the live fleet." />
<div class="mb-5 grid gap-3 sm:grid-cols-3">
    <div class="panel p-4"><p class="text-xs text-zinc-500">Open requests</p><p class="mt-1 text-2xl font-black text-brand-lime">{{ $openCount }}</p></div>
</div>
@if($notifications->isNotEmpty())<div class="panel mb-5 divide-y divide-ink-500">@foreach($notifications as $notice)<a href="{{ $notice->data['url'] ?? route('placement.index') }}" class="block p-4 text-sm text-zinc-300 hover:bg-ink-500"><strong class="text-white">{{ $notice->data['reference'] ?? 'Request' }}</strong> · {{ $notice->data['message'] ?? '' }} @if(!$notice->read_at)<span class="text-brand-lime">New</span>@endif</a>@endforeach</div>@endif
<form method="GET" action="{{ route('placement.index') }}" class="panel mb-5 grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_1fr_1fr_1fr_1fr_auto]">
    <label class="field-label">Search requests<input class="field" name="q" value="{{ $search }}" placeholder="Reference, venue, applicant, address"></label>
    <label class="field-label">Status<select class="field" name="status"><option value="">All stages</option>@foreach(\App\Models\MachinePlacementApplication::STATUSES as $option)@if($option !== 'draft')<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>@endif @endforeach</select></label>
    <label class="field-label">City or district<input class="field" name="city" value="{{ $city }}" placeholder="Dhaka"></label>
    <label class="field-label">Submitted from<input class="field" type="date" name="submitted_from" value="{{ $submittedFrom }}"></label>
    <label class="field-label">Submitted to<input class="field" type="date" name="submitted_to" value="{{ $submittedTo }}"></label>
    <div class="flex items-end gap-2"><button class="btn btn-lime">Search</button><a class="btn btn-dark" href="{{ route('placement.index') }}">Reset</a></div>
</form>
<div class="panel overflow-hidden"><table class="rtable"><thead><tr><th>Reference</th><th>Site</th><th>Applicant</th><th>Stage</th><th>Submitted</th><th></th></tr></thead><tbody>
    @forelse($applications as $application)
        <tr><td data-label="Reference" class="font-bold text-brand-lime">{{ $application->reference }}</td><td data-label="Site"><span class="font-bold text-white">{{ $application->venue_name }}</span><span class="block text-xs text-zinc-400">{{ collect([$application->area, $application->city])->filter()->join(', ') }}</span></td><td data-label="Applicant">{{ $application->applicant?->name ?? 'Former account' }}</td><td data-label="Stage">{{ $application->label() }}</td><td data-label="Submitted">{{ $application->submitted_at?->diffForHumans() ?? '—' }}</td><td><a class="text-link" href="{{ route('placement.show', $application) }}">Review</a></td></tr>
    @empty
        <tr><td colspan="6" class="cell-empty">No placement requests match these filters.</td></tr>
    @endforelse
</tbody></table></div>
<div class="mt-5">{{ $applications->links() }}</div>
@endsection
