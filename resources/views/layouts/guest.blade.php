<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Vendigo') }} · {{ request()->routeIs('register') ? 'Request a machine' : 'Sign in' }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800,900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-ink-950 font-sans antialiased">
    <div class="grid min-h-screen lg:grid-cols-2">
        <main class="flex min-h-screen flex-col justify-center px-5 py-10 sm:px-10 lg:px-16">
            <div class="mx-auto w-full max-w-md">
                <a href="{{ url('/') }}" class="mb-10 inline-flex items-center gap-3 text-2xl font-black italic tracking-tight text-brand-orange no-underline">
                    <x-application-logo class="h-11 w-11" /> VENDIGO
                </a>
                <div class="mb-6">
                    <p class="text-[11px] font-black uppercase tracking-widest text-brand-lime">Vending operations, connected</p>
                    <h1 class="mt-2 text-3xl font-black leading-tight text-white">{{ request()->routeIs('register') ? 'Bring Vendigo to your site' : 'Welcome back' }}</h1>
                    <p class="mt-2 text-sm text-zinc-400">{{ request()->routeIs('register') ? 'Create an account to request a Vendigo-operated machine.' : 'Sign in to manage products, machines, and daily restocking.' }}</p>
                </div>
                <div class="rounded-2xl p-6 shadow-2xl shadow-black/20 sm:p-8 {{ request()->routeIs('register') ? 'bg-ink-700 text-white' : 'bg-white text-gray-900' }}">
                    {{ $slot }}
                </div>
                <p class="mt-6 text-xs text-zinc-500">Vendigo · {{ request()->routeIs('register') ? 'Vending for your location in Bangladesh' : 'Built for vending teams in Bangladesh' }}</p>
            </div>
        </main>
        <aside class="relative hidden overflow-hidden lg:block">
            <img src="{{ config('branding.login_image') }}" alt="A stocked vending machine in a bright Dhaka lobby" class="absolute inset-0 h-full w-full object-cover" fetchpriority="high">
            <div class="absolute inset-0 bg-gradient-to-t from-ink-950/90 via-ink-950/20 to-transparent"></div>
            <div class="absolute bottom-12 left-12 right-12 max-w-xl text-white">
                <p class="text-[11px] font-black uppercase tracking-[0.2em] text-brand-lime">From shelf to service</p>
                <p class="mt-3 text-3xl font-black leading-tight">{{ request()->routeIs('register') ? 'A useful break, right where people need it.' : 'Know what every machine needs, before your team arrives.' }}</p>
            </div>
        </aside>
    </div>
    <x-assistant.widget />
</body>
</html>
