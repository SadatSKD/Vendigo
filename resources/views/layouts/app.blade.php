@php
    $user = Auth::user();
    $nav = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Dashboard', 'dot' => 'bg-brand-lime', 'active' => 'bg-lime-950'],
        ['route' => 'machines.index', 'match' => 'machines.*', 'label' => 'Machines', 'dot' => 'bg-brand-orange', 'active' => 'bg-orange-950'],
        ['route' => 'products.index', 'match' => 'products.*', 'label' => 'Stock Entry', 'dot' => 'bg-brand-red', 'active' => 'bg-red-950', 'admin' => true],
        ['route' => 'low-stock.index', 'match' => 'low-stock.*', 'label' => 'Low Stock Alert', 'dot' => 'bg-brand-purple', 'active' => 'bg-purple-950', 'badge' => $openAlertCount ?? 0],
        ['route' => 'replenishments.index', 'match' => 'replenishments.*', 'label' => 'Replenishment', 'dot' => 'bg-brand-pink', 'active' => 'bg-pink-950'],
        ['route' => 'transactions.index', 'match' => 'transactions.*', 'label' => 'Sales', 'dot' => 'bg-yellow-300', 'active' => 'bg-yellow-950', 'admin' => true],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="dark">
    <title>@yield('title', 'Vendigo') · Vendigo</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ menu: false }" x-effect="document.body.classList.toggle('overflow-hidden', menu)" @keydown.escape.window="menu = false">
<div class="flex min-h-screen">

    {{-- Mobile backdrop --}}
    <div x-cloak x-show="menu" x-transition.opacity @click="menu = false" class="fixed inset-0 z-30 bg-black/70 lg:hidden" aria-hidden="true"></div>

    {{-- Sidebar: slide-over drawer on phones/tablets, fixed column on desktop --}}
    <aside id="sidebar"
           class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col overflow-y-auto border-r border-ink-500 bg-ink-900 px-3 pb-4 pt-5 transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:w-56 lg:shrink-0 lg:translate-x-0 xl:w-60"
           :class="{ 'translate-x-0': menu }">
        <div class="mb-6 flex items-center justify-between px-3">
            <a href="{{ route('dashboard') }}" class="text-3xl font-black italic tracking-tighter text-brand-orange no-underline">VENDIGO</a>
            <button type="button" @click="menu = false" class="rounded-full p-2 text-zinc-400 hover:bg-ink-500 hover:text-white lg:hidden" aria-label="Close menu">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <nav class="grid gap-1.5" aria-label="Main">
            @foreach($nav as $item)
                @continue(!empty($item['admin']) && $user->role !== 'admin')
                <a href="{{ route($item['route']) }}" @click="menu = false"
                   class="side-link {{ request()->routeIs($item['match']) ? 'side-link-active '.$item['active'] : '' }}"
                   @if(request()->routeIs($item['match'])) aria-current="page" @endif>
                    <i class="h-2.5 w-2.5 shrink-0 rounded-full {{ $item['dot'] }}"></i>
                    <span class="truncate">{{ $item['label'] }}</span>
                    @if(!empty($item['badge']))
                        <span class="ml-auto rounded-full bg-red-950 px-2 py-0.5 text-[10px] not-italic text-red-400">{{ $item['badge'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="mt-auto pt-6">
            <p class="px-3 pb-2 text-[10px] font-extrabold uppercase text-zinc-500">Account</p>
            <a href="{{ route('profile.edit') }}" @click="menu = false" class="side-link {{ request()->routeIs('profile.*') ? 'side-link-active' : '' }}"><i class="h-2.5 w-2.5 shrink-0 rounded-full bg-green-600"></i>Settings</a>
            <div class="mt-4 flex items-center gap-3 border-t border-ink-500 px-2 pt-4">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-pink-800 text-[11px] font-black text-white">{{ strtoupper(substr($user->name, 0, 2)) }}</span>
                <span class="min-w-0 flex-1">
                    <strong class="block truncate text-[11px] uppercase">{{ $user->name }}</strong>
                    <small class="block text-[9px] uppercase text-zinc-500">{{ $user->role }}</small>
                </span>
                <form method="POST" action="{{ route('logout') }}">@csrf
                    <button type="submit" class="rounded-md p-1.5 text-[10px] font-black uppercase text-zinc-500 hover:text-white">Log out</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-20 flex h-14 items-center justify-between gap-3 border-b border-ink-500 bg-ink-700/95 px-4 backdrop-blur sm:px-6 lg:h-16 lg:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" @click="menu = true" class="-ml-2 rounded-full p-2 text-zinc-300 hover:bg-ink-500 lg:hidden" aria-label="Open menu" aria-controls="sidebar" :aria-expanded="menu">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="truncate text-[10px] font-black uppercase italic text-zinc-300">Home / @yield('breadcrumb', 'DASHBOARD')</div>
            </div>
            <div class="flex items-center gap-3">
                <a href="{{ route('low-stock.index') }}" class="relative rounded-full p-2 text-yellow-300 hover:bg-ink-500" aria-label="Low stock alerts ({{ $openAlertCount ?? 0 }} active)">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0a3 3 0 11-6 0"/></svg>
                    @if(($openAlertCount ?? 0) > 0)
                        <span class="absolute -right-0.5 -top-0.5 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-brand-red px-1 text-[9px] font-black text-white">{{ $openAlertCount > 99 ? '99+' : $openAlertCount }}</span>
                    @endif
                </a>
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-pink-800 text-[10px] font-black text-white">{{ strtoupper(substr($user->name, 0, 2)) }}</span>
            </div>
        </header>

        <main class="legacy-page mx-auto w-full max-w-[1600px] flex-1 px-4 pb-16 pt-6 sm:px-6 sm:pt-8 lg:px-8">
            @if(session('success'))<div class="flash flash-success" role="status">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="flash flash-error" role="alert">{{ session('error') }}</div>@endif
            @if($errors->any())<div class="flash flash-error" role="alert">{{ $errors->first() }}</div>@endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
