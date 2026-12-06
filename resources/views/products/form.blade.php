@php($editing = $product !== null)
<form action="{{ $editing ? route('products.update', $product) : route('products.create') }}" method="POST" enctype="multipart/form-data" class="grid max-w-5xl gap-5 lg:grid-cols-[minmax(0,1.4fr)_minmax(18rem,1fr)]">
    @csrf
    @if($editing) @method('PUT') @endif
    <section class="panel p-5 sm:p-7">
        <h2 class="text-base font-black uppercase italic text-white">Product details</h2>
        <p class="mt-1 text-xs text-zinc-400">Use the exact name and pack size printed on the item.</p>
        <div class="mt-6 grid gap-5 sm:grid-cols-2">
            <label class="field-label sm:col-span-2">Product name
                <input class="field" type="text" name="name" value="{{ old('name', $product?->name) }}" maxlength="255" placeholder="e.g. PRAN Frooto Mango 250 ml" required>
                @error('name')<span class="text-red-400">{{ $message }}</span>@enderror
            </label>
            <label class="field-label">Category
                <select class="field" name="category">
                    @foreach(['Beverages', 'Snacks', 'Biscuits', 'Dairy', 'Other'] as $option)
                        <option value="{{ $option }}" @selected(old('category', $product?->category ?? 'Other') === $option)>{{ $option }}</option>
                    @endforeach
                </select>
                @error('category')<span class="text-red-400">{{ $message }}</span>@enderror
            </label>
            <label class="field-label">Price (BDT)
                <input class="field" type="number" name="price" value="{{ old('price', $product?->price) }}" step="0.01" min="0.01" placeholder="35.00" required>
                @error('price')<span class="text-red-400">{{ $message }}</span>@enderror
            </label>
            <label class="field-label sm:col-span-2">Catalog quantity available
                <input class="field" type="number" name="quantity_available" value="{{ old('quantity_available', $product?->quantity_available ?? 0) }}" min="0" required>
                <span class="font-medium normal-case tracking-normal text-zinc-500">Machine slot stock is managed separately.</span>
                @error('quantity_available')<span class="text-red-400">{{ $message }}</span>@enderror
            </label>
        </div>
        <div class="mt-7 flex flex-wrap gap-2 border-t border-ink-500 pt-5">
            <button class="btn btn-lime" type="submit">{{ $editing ? 'Save changes' : 'Create product' }}</button>
            <a class="btn btn-dark" href="{{ route('products.index') }}">Cancel</a>
        </div>
    </section>
    <aside class="panel h-fit p-5 sm:p-7">
        <h2 class="text-base font-black uppercase italic text-white">Product image</h2>
        <p class="mt-1 text-xs text-zinc-400">A front-facing package photo works best in the catalog.</p>
        <div class="mt-5 flex aspect-square items-center justify-center rounded-xl bg-gradient-to-br from-zinc-100 to-zinc-200 p-5">
            @if($product?->image_url)
                <img src="{{ $product->image_url }}" alt="{{ $product->name }} package" class="h-full w-full object-contain">
            @else
                <div class="flex flex-col items-center gap-2 text-zinc-500"><x-v.icon name="photo" class="h-10 w-10" /><span class="text-xs">No image yet</span></div>
            @endif
        </div>
        <label class="field-label mt-5" for="product-image">Upload image
            <input id="product-image" type="file" name="image" accept="image/jpeg,image/png,image/webp" class="field cursor-pointer text-xs">
        </label>
        <p class="mt-2 text-xs text-zinc-500">JPG, PNG, or WebP · up to 5 MB · stored in Cloudinary.</p>
        @error('image')<p class="mt-2 text-xs text-red-400">{{ $message }}</p>@enderror
        @if($product?->image_url)
            <label class="mt-4 flex items-center gap-2 text-xs text-zinc-300"><input type="checkbox" name="remove_image" value="1"> Remove current image</label>
        @endif
    </aside>
</form>
