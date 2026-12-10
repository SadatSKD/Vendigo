@extends('layouts.app')
@section('title', $application->reference)
@section('breadcrumb', 'PLACEMENT REQUESTS / '.$application->reference)
@section('content')
@php($mapKey = config('services.google_maps.browser_key'))
@php($isOperator = Auth::user()->role === 'operator')
<x-v.page-header :eyebrow="$isOperator ? 'Site assessment' : 'Placement decision'" :title="$application->venue_name" :subtitle="$application->reference.' · '.$application->label()">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('placement.index') }}">{{ $isOperator ? 'Assessment queue' : 'All requests' }}</a>@if($application->machine)<a class="btn btn-lime" href="{{ route('machines.show', $application->machine) }}">View machine</a>@endif</x-slot:actions>
</x-v.page-header>
<div class="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(17rem,1fr)]">
    <section class="min-w-0">
        <div class="panel p-5 sm:p-6"><div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-black text-white">Proposed site</h2><span class="rounded-full bg-ink-500 px-3 py-1 text-xs font-bold uppercase text-brand-lime">{{ $application->label() }}</span></div>
            <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-zinc-500">Applicant</dt><dd class="text-white">{{ $application->applicant?->name ?? 'Former account' }}</dd></div>
                <div><dt class="text-zinc-500">Email</dt><dd class="text-white">{{ $application->applicant?->email ?? 'Unavailable' }}</dd></div>
                <div><dt class="text-zinc-500">Venue type</dt><dd class="text-white">{{ ucfirst($application->venue_type) }}</dd></div>
                <div><dt class="text-zinc-500">Submitted</dt><dd class="text-white">{{ $application->submitted_at?->timezone('Asia/Dhaka')->format('j M Y, g:i A') ?? '—' }} BD time</dd></div>
                <div class="sm:col-span-2"><dt class="text-zinc-500">Location</dt><dd class="text-white">{{ collect([$application->address, $application->area, $application->city, $application->floor_landmark])->filter()->join(', ') }}</dd></div>
                <div><dt class="text-zinc-500">Site contact</dt><dd class="text-white">{{ $application->site_contact_name }}</dd></div>
                <div><dt class="text-zinc-500">Phone</dt><dd class="text-white">{{ $application->site_contact_phone }}</dd></div>
                <div><dt class="text-zinc-500">Daily visitors</dt><dd class="text-white">{{ str_replace('_', '–', $application->daily_visitors_band) }}</dd></div>
                <div><dt class="text-zinc-500">Power</dt><dd class="text-white">{{ ucfirst($application->power_available) }}</dd></div>
                <div><dt class="text-zinc-500">Access hours</dt><dd class="text-white">{{ $application->access_hours }}</dd></div>
                <div><dt class="text-zinc-500">Product interests</dt><dd class="text-white">{{ collect($application->preferred_products)->join(', ') ?: 'Not specified' }}</dd></div>
                @if($application->placement_notes)<div class="sm:col-span-2"><dt class="text-zinc-500">Placement notes</dt><dd class="whitespace-pre-line text-white">{{ $application->placement_notes }}</dd></div>@endif
                @if($application->decision_reason)<div class="sm:col-span-2"><dt class="text-zinc-500">Decision reason</dt><dd class="text-white">{{ $application->decision_reason }}</dd></div>@endif
            </dl>
            @if($application->image_url)<img src="{{ $application->image_url }}" alt="Proposed machine site" class="mt-6 max-h-96 w-full rounded-xl object-cover">@endif
        </div>

        <x-v.section :title="$isOperator ? 'Assessment actions' : 'Decision and installation'" :subtitle="$isOperator ? 'Record the site review and visit; an admin makes the final decision.' : 'Only permitted actions for this stage are shown.'" />
        <div class="panel space-y-5 p-5 sm:p-6">
            @if($application->status === 'submitted')
                <form method="POST" action="{{ route('placement.review', $application) }}" class="space-y-3">@csrf<input type="hidden" name="action" value="start"><label class="field-label">Internal review note (optional)<textarea class="field min-h-20" name="internal_note" maxlength="2000"></textarea></label><button class="btn btn-lime">Start review</button></form>
            @elseif($application->status === 'under_review')
                <form method="POST" action="{{ route('placement.review', $application) }}" class="space-y-3">@csrf<input type="hidden" name="action" value="schedule_visit"><label class="field-label">Site visit time (Bangladesh)<input class="field" type="datetime-local" name="site_visit_at" required></label><label class="field-label">Internal note (optional)<textarea class="field min-h-20" name="internal_note" maxlength="2000"></textarea></label><button class="btn btn-dark">Schedule site visit</button></form>
            @elseif($application->status === 'site_visit_scheduled')
                <p class="text-sm text-zinc-300">Visit scheduled for {{ $application->site_visit_at?->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} BD time.</p>
                <form method="POST" action="{{ route('placement.review', $application) }}" class="space-y-3">@csrf<input type="hidden" name="action" value="complete_visit"><label class="field-label">Internal visit note<textarea class="field min-h-20" name="internal_note" maxlength="2000" required></textarea></label><button class="btn btn-dark">Complete visit</button></form>
            @endif
            @if(Auth::user()->role === 'admin' && in_array($application->status, ['under_review', 'site_visit_scheduled'], true))
                <div class="grid gap-4 border-t border-ink-500 pt-5 sm:grid-cols-2"><form method="POST" action="{{ route('placement.decision', $application) }}" class="space-y-3">@csrf<input type="hidden" name="decision" value="approved"><label class="field-label">Decision note (optional)<textarea class="field min-h-20" name="reason" maxlength="2000"></textarea></label><button class="btn btn-lime" onclick="return confirm('Approve this site?')">Approve site</button></form><form method="POST" action="{{ route('placement.decision', $application) }}" class="space-y-3">@csrf<input type="hidden" name="decision" value="rejected"><label class="field-label">Reason shown to applicant<textarea class="field min-h-20" name="reason" maxlength="2000" required></textarea></label><button class="btn btn-dark" onclick="return confirm('Reject this site?')">Reject site</button></form></div>
            @endif
            @if(Auth::user()->role === 'admin' && $application->status === 'approved')<form method="POST" action="{{ route('placement.schedule', $application) }}" class="space-y-3">@csrf<label class="field-label">Installation date and time (Bangladesh)<input class="field" type="datetime-local" name="installation_at" required></label><button class="btn btn-lime">Schedule installation</button></form>@endif
            @if(Auth::user()->role === 'admin' && $application->status === 'installation_scheduled')<div class="space-y-3"><p class="text-sm text-zinc-300">Installation scheduled for {{ $application->installation_at?->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} BD time.</p><a class="btn btn-lime" href="{{ route('machines.create', ['application' => $application->id]) }}">Install and configure machine</a></div>@endif
            @if($isOperator && in_array($application->status, ['approved', 'installation_scheduled'], true))<p class="text-sm text-zinc-300">The admin has completed the placement decision. Installation planning is handled by the admin. You can view the outcome and activity below.</p>@endif
            @if(in_array($application->status, ['installed','rejected','withdrawn'], true))<p class="text-sm text-zinc-400">This request has no further review actions.</p>@endif
        </div>
    </section>
    <aside class="min-w-0">
        <div class="panel p-4"><h2 class="text-sm font-black text-white">Site map</h2><p class="mt-1 text-xs text-zinc-400">Applicant coordinates are provisional until staff verify the machine entrance.</p>
            @if($mapKey)<div data-machine-map data-map-key="{{ $mapKey }}" data-machine-name="{{ $application->venue_name }}" data-address="{{ $application->address.' '.$application->city }}" data-latitude="{{ $application->latitude }}" data-longitude="{{ $application->longitude }}" class="relative mt-3 overflow-hidden rounded-xl bg-ink-600"><div data-map-canvas class="h-64 w-full xl:h-80" role="region" aria-label="Proposed site map"></div><div data-map-loading class="absolute inset-0 flex items-center justify-center bg-ink-600 text-xs text-zinc-300">Loading map preview…</div></div><p class="mt-3 text-xs text-zinc-300" data-map-status role="status">{{ $application->latitude ? 'Applicant-provided pin; verify before installation.' : 'Area overview only. No applicant pin.' }}</p>@else<div class="mt-3 rounded-xl bg-ink-600 p-5 text-sm text-zinc-300">Map unavailable. Use the written address during review.</div>@endif
        </div>
        <div class="panel mt-5 p-5"><h2 class="text-sm font-black text-white">Activity</h2><ol class="mt-4 space-y-4">@foreach($application->events->sortByDesc('created_at') as $event)<li class="border-l-2 border-brand-lime pl-4"><p class="text-sm text-white">{{ $event->public_message }}</p>@if($event->internal_note)<p class="mt-1 rounded-lg bg-ink-600 p-2 text-xs text-zinc-300">Staff note: {{ $event->internal_note }}</p>@endif<p class="mt-1 text-xs text-zinc-500">{{ $event->actor?->name ?? 'Former user' }} · {{ $event->created_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} BD</p></li>@endforeach</ol></div>
    </aside>
</div>
@endsection
