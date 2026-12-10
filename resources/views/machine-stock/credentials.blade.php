@extends('layouts.app')
@section('title', 'Machine API access')
@section('breadcrumb', 'MACHINES / '.$machine->code.' / API ACCESS')
@section('content')
<x-v.page-header eyebrow="Machine integration" title="Machine API access" :subtitle="$machine->code.' · '.$machine->name">
    <x-slot:actions><a class="btn btn-dark" href="{{ route('machines.show', $machine) }}">Back to machine</a></x-slot:actions>
</x-v.page-header>
@if(session('machine_token'))
    <div class="panel mb-5 border border-amber-500 p-5"><h2 class="font-black text-white">Copy this token now</h2><p class="mt-1 text-xs text-zinc-300">Only its hash is saved to the credential record. This one-time display disappears after the next request. Keep the token outside the repository and browser code.</p><div class="field mt-3 select-all break-all font-mono text-sm">{{ session('machine_token') }}</div></div>
@endif
<form method="POST" action="{{ route('machines.credentials.store', $machine) }}" class="panel mb-5 grid gap-3 p-5 sm:grid-cols-[1fr_auto] sm:items-end">
    @csrf
    <label class="field-label">Credential name<input class="field" name="name" maxlength="100" required placeholder="Demo machine simulator"></label>
    <button class="btn btn-lime">Issue machine token</button>
</form>
<div class="panel divide-y divide-ink-500">
    @forelse($credentials as $credential)
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"><div><strong class="text-white">{{ $credential->name }}</strong><p class="text-xs text-zinc-400">Issued {{ $credential->created_at->timezone('Asia/Dhaka')->format('j M Y') }} · Last used {{ $credential->last_used_at?->timezone('Asia/Dhaka')->format('j M Y, g:i A') ?? 'Never' }} · {{ $credential->revoked_at ? 'Revoked' : 'Active' }}</p></div>@if(!$credential->revoked_at)<form method="POST" action="{{ route('machines.credentials.revoke', [$machine, $credential]) }}">@csrf<button class="btn btn-dark">Revoke</button></form>@endif</div>
    @empty<p class="p-5 text-sm text-zinc-400">No machine credentials issued yet.</p>@endforelse
</div>
<div class="panel mt-5 p-5 text-sm"><h2 class="font-black text-white">Products in a full report</h2><p class="mt-1 text-xs text-zinc-400">Include every product ID below once. Send its current count, even when that count did not change.</p><div class="mt-3 grid gap-2 sm:grid-cols-2">@forelse($machine->stocks as $stock)<div class="rounded-lg bg-ink-500 p-3"><strong class="text-white">{{ $stock->product?->name ?? 'Former product' }}</strong><span class="block font-mono text-xs text-zinc-300">product_id: {{ $stock->product_id }} · capacity: {{ $stock->capacity }}</span></div>@empty<p class="text-zinc-400">Configure stock products before sending a report.</p>@endforelse</div></div>
@endsection
