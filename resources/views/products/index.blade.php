@extends('layouts.app')
@section('title', 'Product Catalog')
@section('breadcrumb', 'PRODUCTS')
@section('content')
<x-v.page-header eyebrow="Inventory · Bangladesh assortment" title="Product Catalog" subtitle="Browse the items available for vending machines. Prices are shown in Bangladeshi taka.">
    <x-slot:actions>
        <a class="btn btn-lime" href="{{ route('products.create') }}"><x-v.icon name="plus" class="h-4 w-4" /> Add product</a>
    </x-slot:actions>
</x-v.page-header>

<form method="GET" action="{{ route('products.index') }}" class="panel mb-5 grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_10rem_10rem_auto] sm:items-end" aria-label="Filter products">
    <label class="field-label">Search products
        <span class="relative"><x-v.icon name="search" class="pointer-events-none absolute left-3 top-3 h-4 w-4 text-zinc-500" /><input class="field pl-9" name="q" value="{{ $search }}" placeholder="Name or brand" maxlength="120"></span>
    </label>
    <label class="field-label">Category
        <select class="field" name="category">
            <option value="">All categories</option>
            @foreach(['Beverages', 'Snacks', 'Biscuits', 'Dairy', 'Other'] as $option)
                <option value="{{ $option }}" @selected($category === $option)>{{ $option }}</option>
            @endforeach
        </select>
    </label>
    <label class="field-label">Sort by
        <select class="field" name="sort">
            <option value="name" @selected($sortField === 'name')>Name</option>
            <option value="price" @selected($sortField === 'price')>Price</option>
            <option value="quantity_available" @selected($sortField === 'quantity_available')>Available quantity</option>
            <option value="id" @selected($sortField === 'id')>Recently added</option>
        </select>
    </label>
    <div class="flex gap-2">
        <input type="hidden" name="direction" value="{{ $sortField === 'id' ? 'desc' : 'asc' }}">
        <button class="btn btn-lime flex-1">Apply</button>
        @if($search !== '' || $category !== '' || request()->has('sort'))<a class="btn btn-dark" href="{{ route('products.index') }}">Reset</a>@endif
    </div>
</form>

<div class="mb-4 flex items-center justify-between text-xs text-zinc-400">
    <p>{{ $products->total() }} {{ Str::plural('product', $products->total()) }} found</p>
    <p>Catalog quantities are separate from machine slot stock.</p>
</div>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
    @forelse($products as $product)
        <article class="panel group flex flex-col overflow-hidden transition hover:border-ink-400 hover:shadow-xl hover:shadow-black/20">
            <div class="relative flex aspect-[4/3] items-center justify-center bg-gradient-to-br from-zinc-100 to-zinc-200 p-5">
                @if($product->image_url)
                    <img src="{{ $product->image_url }}" alt="{{ $product->name }} package" class="h-full w-full object-contain transition duration-300 group-hover:scale-105" loading="lazy">
                @else
                    <div class="flex flex-col items-center gap-2 text-zinc-500"><x-v.icon name="products" class="h-10 w-10" /><span class="text-xs">Image not added</span></div>
                @endif
                <span class="absolute left-3 top-3 rounded-full bg-ink-900/90 px-2.5 py-1 text-[10px] font-black uppercase tracking-wide text-white">{{ $product->category }}</span>
            </div>
            <div class="flex flex-1 flex-col p-4">
                <p class="text-[10px] font-bold uppercase tracking-widest text-zinc-500">Product #{{ $product->id }}</p>
                <h2 class="mt-1 min-h-12 text-base font-bold leading-snug text-white">{{ $product->name }}</h2>
                <div class="mt-3 flex items-end justify-between gap-3">
                    <p class="text-xl font-black text-brand-lime">৳{{ number_format($product->price, 2) }}</p>
                    <span class="pill {{ $product->quantity_available > 10 ? 'pill-good' : 'pill-warning' }}">{{ $product->quantity_available }} available</span>
                </div>
                <div class="mt-4 flex items-center gap-2 border-t border-ink-500 pt-4">
                    <a class="btn btn-dark flex-1" href="{{ route('products.edit', $product) }}">Edit product</a>
                    <form action="{{ route('products.destroy', $product) }}" method="POST" onsubmit="return confirm('Delete this product?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="rounded-full border border-red-900 px-3 py-2 text-[11px] font-black uppercase text-red-400 transition hover:bg-red-950">Delete</button>
                    </form>
                </div>
            </div>
        </article>
    @empty
        <div class="panel col-span-full flex flex-col items-center gap-3 px-6 py-14 text-center"><x-v.icon name="search" class="h-10 w-10 text-zinc-500" /><h2 class="text-lg font-bold">No products found</h2><p class="text-xs text-zinc-400">Try another search or category.</p><a class="btn btn-dark" href="{{ route('products.index') }}">Clear filters</a></div>
    @endforelse
</div>

@if($products->hasPages())<div class="mt-6">{{ $products->links() }}</div>@endif
@endsection
