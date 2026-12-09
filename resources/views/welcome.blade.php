<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <title>Vendigo · Request a vending machine</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-ink-900 text-white">
    <header class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-6 sm:px-8">
        <a href="{{ url('/') }}" class="flex items-center gap-3 text-xl font-black uppercase italic text-brand-lime"><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-ink-500 text-brand-orange">V.</span> Vendigo</a>
        <nav class="flex items-center gap-3 text-sm font-bold"><a class="text-zinc-300 hover:text-white" href="{{ route('login') }}">Log in</a><a class="btn btn-lime" href="{{ route('register') }}">Request a machine</a></nav>
    </header>
    <main>
        <section class="mx-auto grid max-w-7xl items-center gap-10 px-5 pb-20 pt-12 sm:px-8 lg:grid-cols-2 lg:pb-28 lg:pt-24">
            <div>
                <p class="text-xs font-black uppercase tracking-[0.25em] text-brand-orange">Vending for your location</p>
                <h1 class="mt-5 max-w-2xl text-5xl font-black uppercase italic leading-[1.02] text-brand-lime sm:text-6xl">A better break starts here.</h1>
                <p class="mt-6 max-w-xl text-lg leading-relaxed text-zinc-300">Have an office, campus, clinic, or other busy site? Tell us about it. Vendigo reviews your location, then installs and operates the machine if the site is a fit.</p>
                <div class="mt-8 flex flex-wrap gap-3"><a class="btn btn-lime min-h-12 px-6" href="{{ route('register') }}">Apply for a machine</a><a class="btn btn-dark min-h-12 px-6" href="{{ route('login') }}">Track an application</a></div>
                <p class="mt-4 text-xs text-zinc-500">Submitting a request does not guarantee installation.</p>
            </div>
            <div class="panel relative overflow-hidden p-6 sm:p-8">
                <div class="absolute -right-20 -top-20 h-64 w-64 rounded-full bg-brand-lime/10 blur-3xl"></div>
                <p class="text-xs font-black uppercase tracking-widest text-zinc-500">How placement works</p>
                <ol class="relative mt-6 space-y-6">
                    <li class="flex gap-4"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-lime font-black text-black">1</span><div><h2 class="font-black">Tell us about the site</h2><p class="mt-1 text-sm text-zinc-400">Share the address, visitors, access hours, and an optional photo.</p></div></li>
                    <li class="flex gap-4"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-lime font-black text-black">2</span><div><h2 class="font-black">We review the location</h2><p class="mt-1 text-sm text-zinc-400">Our team checks suitability and may arrange a site visit.</p></div></li>
                    <li class="flex gap-4"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-lime font-black text-black">3</span><div><h2 class="font-black">Vendigo installs and operates</h2><p class="mt-1 text-sm text-zinc-400">Once approved and scheduled, we set up the machine and keep it stocked.</p></div></li>
                </ol>
            </div>
        </section>
    </main>
    <x-assistant.widget />
</body>
</html>
