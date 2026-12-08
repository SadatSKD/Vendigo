@extends('layouts.app')
@section('title', 'My Applications')
@section('breadcrumb', 'MY APPLICATIONS')
@section('content')
<x-v.page-header eyebrow="Site host" title="My applications" subtitle="Ask Vendigo to install and operate a machine at your location. Track each request here.">
    <x-slot:actions><a class="btn btn-lime" href="{{ route('applications.create') }}">Request a machine</a></x-slot:actions>
</x-v.page-header>

@unless(Auth::user()->hasVerifiedEmail())
    <div class="panel mb-5 p-5 text-sm text-zinc-300">
        <strong class="text-white">Verify your email before submitting.</strong>
        <p class="mt-1">You can save a draft now. Check your inbox for the verification link.</p>
        <form method="POST" action="{{ route('verification.send') }}" class="mt-3">@csrf<button class="btn btn-dark">Send verification email again</button></form>
    </div>
@endunless

@if($notifications->isNotEmpty())
    <x-v.section title="Updates" subtitle="Recent messages about your applications" />
    <div class="panel divide-y divide-ink-500">
        @foreach($notifications as $notice)
            <a class="block p-4 text-sm hover:bg-ink-500" href="{{ $notice->data['url'] ?? route('applications.index') }}">
                <span class="font-bold text-white">{{ $notice->data['reference'] ?? 'Application' }}</span>
                <span class="ml-2 text-zinc-300">{{ $notice->data['message'] ?? '' }}</span>
                @if(!$notice->read_at)<span class="ml-2 text-brand-lime">New</span>@endif
            </a>
        @endforeach
    </div>
@endif

<x-v.section title="Requests" subtitle="Only your submitted and draft requests appear here" />
<div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
    @forelse($applications as $application)
        <a href="{{ route('applications.show', $application) }}" class="panel block p-5 transition hover:border-brand-lime">
            <div class="flex items-start justify-between gap-3"><span class="text-xs font-black text-brand-lime">{{ $application->reference }}</span><span class="rounded-full bg-ink-500 px-2 py-1 text-[10px] font-bold uppercase text-white">{{ $application->label() }}</span></div>
            <h2 class="mt-4 text-lg font-black text-white">{{ $application->venue_name ?: 'Untitled draft' }}</h2>
            <p class="mt-1 text-sm text-zinc-400">{{ collect([$application->area, $application->city])->filter()->join(', ') ?: 'Location not entered yet' }}</p>
            <p class="mt-5 text-xs text-zinc-500">Updated {{ $application->updated_at->diffForHumans() }}</p>
        </a>
    @empty
        <div class="panel p-8 text-center md:col-span-2 xl:col-span-3"><h2 class="text-lg font-black text-white">No applications yet</h2><p class="mt-2 text-sm text-zinc-400">Tell us about your location to start a request.</p><a href="{{ route('applications.create') }}" class="btn btn-lime mt-5">Start application</a></div>
    @endforelse
</div>
<div class="mt-5">{{ $applications->links() }}</div>
@endsection
