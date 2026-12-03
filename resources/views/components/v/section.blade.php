@props(['title', 'subtitle' => null])
<div class="mb-3 mt-8 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0">
        <h2 class="text-sm font-black uppercase italic">{{ $title }}</h2>
        @if($subtitle)<p class="mt-1 text-[11px] text-zinc-500">{{ $subtitle }}</p>@endif
    </div>
    @if(isset($actions) && $actions->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2 [&>form]:contents">{{ $actions }}</div>
    @endif
</div>
