@extends('layouts.app')
@section('title', $application->reference)
@section('breadcrumb', 'MY APPLICATIONS / '.$application->reference)
@section('content')
<x-v.page-header eyebrow="Placement request" :title="$application->venue_name ?: 'Untitled draft'" :subtitle="$application->reference.' · '.$application->label()">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('applications.index') }}">My applications</a>@if($application->status === 'draft')<a class="btn btn-lime" href="{{ route('applications.edit', $application) }}">Edit draft</a>@endif</x-slot:actions>
</x-v.page-header>
@if($application->status === 'draft')
    <div class="panel mb-5 flex flex-wrap items-center justify-between gap-4 border border-amber-500 p-4 sm:p-5" role="status"><div><strong class="text-amber-300">Draft — not sent to Vendigo</strong><p class="mt-1 text-sm text-zinc-300">Admins cannot review this request until you submit it.</p></div><form method="POST" action="{{ route('applications.submit', $application) }}">@csrf<button class="btn btn-lime">Submit application</button></form></div>
@endif
<div class="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(17rem,1fr)]">
    <section class="panel p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3"><h2 class="text-lg font-black text-white">Site details</h2><span class="rounded-full bg-ink-500 px-3 py-1 text-xs font-bold uppercase text-brand-lime">{{ $application->label() }}</span></div>
        <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-zinc-500">Venue</dt><dd class="text-white">{{ $application->venue_name ?: 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Type</dt><dd class="text-white">{{ $application->venue_type ? ucfirst($application->venue_type) : 'Not entered' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-zinc-500">Address</dt><dd class="text-white">{{ collect([$application->address, $application->area, $application->city, $application->floor_landmark])->filter()->join(', ') ?: 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Contact</dt><dd class="text-white">{{ $application->site_contact_name ?: 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Phone</dt><dd class="text-white">{{ $application->site_contact_phone ?: 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Daily visitors</dt><dd class="text-white">{{ $application->daily_visitors_band ? str_replace('_', '–', $application->daily_visitors_band) : 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Power outlet</dt><dd class="text-white">{{ $application->power_available ? ucfirst($application->power_available) : 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Access hours</dt><dd class="text-white">{{ $application->access_hours ?: 'Not entered' }}</dd></div>
            <div><dt class="text-zinc-500">Product interests</dt><dd class="text-white">{{ collect($application->preferred_products)->join(', ') ?: 'Not specified' }}</dd></div>
            @if($application->placement_notes)<div class="sm:col-span-2"><dt class="text-zinc-500">Placement notes</dt><dd class="whitespace-pre-line text-white">{{ $application->placement_notes }}</dd></div>@endif
        </dl>
        @if($application->image_url)<img src="{{ $application->image_url }}" alt="Proposed site" class="mt-6 max-h-80 w-full rounded-xl object-cover">@endif
        @if(in_array($application->status, ['draft','submitted','under_review','site_visit_scheduled','approved'], true))<form method="POST" action="{{ route('applications.withdraw', $application) }}" class="mt-4">@csrf<button class="text-sm text-red-400 underline" onclick="return confirm('Withdraw this application?')">Withdraw request</button></form>@endif
    </section>
    <aside class="min-w-0"><div class="panel p-5"><h2 class="text-sm font-black text-white">Progress</h2><ol class="mt-4 space-y-4">@foreach($application->events->sortByDesc('created_at') as $event)<li class="border-l-2 border-brand-lime pl-4"><p class="text-sm text-white">{{ $event->public_message }}</p><p class="mt-1 text-xs text-zinc-500">{{ $event->created_at->timezone('Asia/Dhaka')->format('j M Y, g:i A') }} BD time</p></li>@endforeach</ol></div>
        @if($application->machine)<div class="panel mt-5 p-5 text-sm text-zinc-300"><h2 class="font-black text-white">Installed machine</h2><p class="mt-2">{{ $application->machine->name }}</p><p class="mt-1">{{ $application->machine->is_active ? 'Active' : 'Awaiting activation' }}</p></div>@endif
    </aside>
</div>
@endsection
