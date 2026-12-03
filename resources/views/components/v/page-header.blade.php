@props(['eyebrow' => null, 'title', 'subtitle' => null])
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        @if($eyebrow)<p class="mb-2 text-[10px] font-black uppercase tracking-widest text-zinc-500">{{ $eyebrow }}</p>@endif
        <h1 class="text-2xl font-black uppercase italic leading-tight tracking-tight text-brand-lime sm:text-3xl">{{ $title }}</h1>
        @if($subtitle)<p class="mt-2 max-w-2xl text-xs text-zinc-400">{{ $subtitle }}</p>@endif
    </div>
    @if(isset($actions) && $actions->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 [&>form]:contents">{{ $actions }}</div>
    @endif
</div>
