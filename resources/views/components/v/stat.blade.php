@props(['label', 'value', 'hint' => null, 'tone' => 'text-white'])
<div class="stat-card min-w-0">
    <span class="stat-label">{{ $label }}</span>
    <strong class="stat-value truncate {{ $tone }}">{{ $value }}</strong>
    @if($hint)<small class="mt-1.5 block truncate text-[10px] text-zinc-500">{{ $hint }}</small>@endif
</div>
