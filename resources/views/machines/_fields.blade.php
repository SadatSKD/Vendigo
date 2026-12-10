@php($editing = isset($machine) && $machine !== null)
<div class="grid gap-5 p-4 xl:grid-cols-[minmax(0,1fr)_minmax(18rem,0.85fr)] sm:p-6">
    <div class="grid content-start gap-4 sm:grid-cols-2">
        @if(!$editing)
            <label class="field-label">Machine ID / Code<input class="field" name="code" value="{{ old('code') }}" placeholder="VM-001" required></label>
        @else
            <div class="field-label">Machine ID / Code<div class="field mt-1 text-zinc-300">{{ $machine->code }}</div><small>Machine IDs cannot be changed.</small></div>
        @endif
        <label class="field-label">Machine name<input class="field" name="name" value="{{ old('name', $machine?->name ?? $application?->venue_name) }}" maxlength="120" required></label>
        <label class="field-label sm:col-span-2">Written address<input class="field" name="location" value="{{ old('location', $machine?->location ?? $application?->address) }}" maxlength="255" required></label>
        <label class="field-label">Latitude (optional)<input class="field" type="number" step="any" min="-90" max="90" name="latitude" value="{{ old('latitude', $machine?->latitude ?? $application?->latitude) }}"></label>
        <label class="field-label">Longitude (optional)<input class="field" type="number" step="any" min="-180" max="180" name="longitude" value="{{ old('longitude', $machine?->longitude ?? $application?->longitude) }}"></label>
        <p class="sm:col-span-2 text-xs text-zinc-400">Choose the machine entrance on the map, or enter both coordinates after checking them. A written address works without a pin.</p>
        @if($editing && $machine->latitude !== null && $machine->longitude !== null)
            <fieldset class="sm:col-span-2 rounded-xl border border-ink-500 p-3 text-xs text-zinc-300">
                <legend class="px-1 font-bold">If you change the address, what should happen to the saved pin?</legend>
                <div class="mt-2 flex flex-wrap gap-4">
                    <label><input type="radio" name="pin_decision" value="keep" @checked(old('pin_decision') === 'keep')> Keep checked pin</label>
                    <label><input type="radio" name="pin_decision" value="move" @checked(old('pin_decision') === 'move')> Move pin</label>
                    <label><input type="radio" name="pin_decision" value="clear" @checked(old('pin_decision') === 'clear')> Clear pin</label>
                </div>
                @error('pin_decision')<p class="mt-2 text-red-400">{{ $message }}</p>@enderror
            </fieldset>
        @endif
        <label class="field-label">Model<input class="field" name="model" value="{{ old('model', $machine?->model) }}" maxlength="120" placeholder="VendPro X2"></label>
        <label class="field-label">Contact person<input class="field" name="contact_person" value="{{ old('contact_person', $machine?->contact_person ?? $application?->site_contact_name) }}" maxlength="120" placeholder="Site contact"></label>
        @if(Auth::user()->role === 'admin')
            <label class="field-label">Machine threshold<input class="field" type="number" min="0" max="100000" name="threshold" value="{{ old('threshold', $machine?->threshold) }}" placeholder="Use default"></label>
        @else
            <div class="field-label">Machine threshold<div class="field mt-1 text-zinc-300">{{ $machine?->threshold ?? 'Uses Vendigo default' }}</div><small>Admins manage stock thresholds.</small></div>
        @endif
        @unless($editing)
            <label class="field-label sm:col-span-2">Machine image (optional)<input class="field" type="file" name="image" accept="image/jpeg,image/png,image/webp"><span class="text-[11px] text-zinc-500">JPG, PNG or WebP, up to 5 MB. Stored in Cloudinary.</span></label>
        @endunless
    </div>
    <aside class="min-w-0">
        <h2 class="text-sm font-black text-white">Choose entrance on map</h2>
        <p class="mt-1 text-xs text-zinc-400">Click the actual entrance to set the pin. Save the form to keep it.</p>
        @if(config('services.google_maps.browser_key'))
            <div data-machine-map data-map-key="{{ config('services.google_maps.browser_key') }}"
                 data-machine-name="{{ old('name', $machine?->name ?? $application?->venue_name ?? 'New machine') }}"
                 data-address="{{ old('location', $machine?->location ?? $application?->address) }}"
                 data-latitude="{{ old('latitude', $machine?->latitude ?? $application?->latitude) }}"
                 data-longitude="{{ old('longitude', $machine?->longitude ?? $application?->longitude) }}"
                 class="relative mt-3 overflow-hidden rounded-xl bg-ink-600">
                <div data-map-canvas class="h-72 w-full xl:h-96" role="region" aria-label="Machine entrance map"></div>
                <div data-map-loading class="absolute inset-0 flex items-center justify-center bg-ink-600 text-xs text-zinc-300">Loading map…</div>
            </div>
            <p data-map-status class="mt-2 text-xs text-zinc-300" role="status">{{ $editing && $machine->latitude !== null ? 'Saved pin shown. Select a new position to move it.' : 'No saved pin. Click the map to choose one.' }}</p>
        @else
            <div class="mt-3 rounded-xl border border-ink-500 p-5 text-xs text-zinc-300">Map unavailable. Enter the address and optional checked coordinates manually.</div>
        @endif
        <button type="button" data-clear-machine-pin class="btn btn-dark mt-3">Clear pin</button>
    </aside>
</div>
