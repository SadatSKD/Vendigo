@extends('layouts.app')
@section('title', 'Purchase Product')
@section('breadcrumb', 'PURCHASE')
@section('content')
<x-v.page-header eyebrow="Legacy purchase flow" title="Purchase Product" subtitle="This records an account purchase; it does not change a machine's slot stock." />
<div class="grid max-w-4xl gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
    <div class="panel flex aspect-square items-center justify-center bg-gradient-to-br from-zinc-100 to-zinc-200 p-8">
        @if($product->image_url)
            <img src="{{ $product->image_url }}" alt="{{ $product->name }} package" class="h-full w-full object-contain">
        @else
            <x-v.icon name="products" class="h-16 w-16 text-zinc-500" />
        @endif
    </div>
    <div class="panel h-fit p-6">
        <span class="pill pill-info">{{ $product->category }}</span>
        <h2 class="mt-4 text-2xl font-black text-white">{{ $product->name }}</h2>
        <p class="mt-3 text-3xl font-black text-brand-lime">৳{{ number_format($product->price, 2) }}</p>
        <p class="mt-2 text-xs text-zinc-400">{{ $product->quantity_available }} available in the catalog</p>
        @if(session('error'))<p class="flash flash-error mt-4">{{ session('error') }}</p>@endif
        <form action="{{ route('products.purchase', $product) }}" method="POST" class="mt-7 border-t border-ink-500 pt-5">
            @csrf
            <label class="field-label">Quantity
                <input class="field" type="number" name="quantity" min="1" max="{{ $product->quantity_available }}" value="{{ old('quantity', 1) }}" required>
                @error('quantity')<span class="text-red-400">{{ $message }}</span>@enderror
            </label>
            <div class="mt-6 flex gap-2">
                <button class="btn btn-lime" type="submit">Confirm purchase</button>
                <a class="btn btn-dark" href="{{ route('dashboard') }}">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
