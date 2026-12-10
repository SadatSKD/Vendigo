@extends('layouts.app')
@section('title', $application ? 'Edit Application' : 'Request a Machine')
@section('breadcrumb', 'MY APPLICATIONS / FORM')
@section('content')
@php($mapKey = config('services.google_maps.browser_key'))
<x-v.page-header eyebrow="Machine request" :title="$application ? 'Edit application draft' : 'Request a vending machine'" subtitle="Submit request sends your site to Vendigo for review. Save draft keeps it private until you are ready.">
    <x-slot:actions><a class="btn btn-dark" href="{{ $application ? route('applications.show', $application) : route('applications.index') }}">Back</a></x-slot:actions>
</x-v.page-header>
<form method="POST" action="{{ $application ? route('applications.update', $application) : route('applications.store') }}" enctype="multipart/form-data" data-machine-location-form class="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(17rem,1fr)]">
    @csrf @if($application)@method('PATCH')@endif
    <div class="panel p-5 sm:p-6">
        <h2 class="text-base font-black text-white">Site and contact</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <label class="field-label">Venue name<input class="field" name="venue_name" maxlength="120" value="{{ old('venue_name', $application?->venue_name) }}" placeholder="Bashundhara Office Tower"></label>
            <label class="field-label">Venue type<select class="field" name="venue_type"><option value="">Choose type</option>@foreach(\App\Models\MachinePlacementApplication::VENUE_TYPES as $type)<option value="{{ $type }}" @selected(old('venue_type', $application?->venue_type) === $type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
            <label class="field-label sm:col-span-2">Street address<input class="field" name="address" maxlength="255" value="{{ old('address', $application?->address) }}" placeholder="Building and road number"></label>
            <label class="field-label">Area<input class="field" name="area" maxlength="120" value="{{ old('area', $application?->area) }}" placeholder="Bashundhara"></label>
            <label class="field-label">City or district<input class="field" name="city" maxlength="120" value="{{ old('city', $application?->city) }}" placeholder="Dhaka"></label>
            <label class="field-label sm:col-span-2">Floor or landmark (optional)<input class="field" name="floor_landmark" maxlength="160" value="{{ old('floor_landmark', $application?->floor_landmark) }}"></label>
            <label class="field-label">Site contact name<input class="field" name="site_contact_name" maxlength="120" value="{{ old('site_contact_name', $application?->site_contact_name ?? Auth::user()->name) }}"></label>
            <label class="field-label">Bangladeshi mobile number<input class="field" name="site_contact_phone" inputmode="tel" value="{{ old('site_contact_phone', $application?->site_contact_phone) }}" placeholder="01XXXXXXXXX"></label>
        </div>

        <h2 class="mt-8 border-t border-ink-500 pt-6 text-base font-black text-white">Site suitability</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <label class="field-label">Daily visitors<select class="field" name="daily_visitors_band"><option value="">Choose range</option>@foreach(['under_50' => 'Under 50', '50_149' => '50–149', '150_299' => '150–299', '300_plus' => '300+', 'unsure' => 'Not sure'] as $value => $label)<option value="{{ $value }}" @selected(old('daily_visitors_band', $application?->daily_visitors_band) === $value)>{{ $label }}</option>@endforeach</select></label>
            <label class="field-label">Power outlet available<select class="field" name="power_available"><option value="">Choose answer</option>@foreach(['yes' => 'Yes', 'no' => 'No', 'unknown' => 'Not sure'] as $value => $label)<option value="{{ $value }}" @selected(old('power_available', $application?->power_available) === $value)>{{ $label }}</option>@endforeach</select></label>
            <label class="field-label sm:col-span-2">Opening and access hours<input class="field" name="access_hours" maxlength="160" value="{{ old('access_hours', $application?->access_hours) }}" placeholder="Sun–Thu, 9 AM–6 PM"></label>
            <label class="field-label sm:col-span-2">Where could a machine fit?<textarea class="field min-h-24" name="placement_notes" maxlength="3000" placeholder="Describe the space, access, and any constraints">{{ old('placement_notes', $application?->placement_notes) }}</textarea></label>
        </div>
        <fieldset class="mt-5"><legend class="field-label">Products visitors might like (optional)</legend><div class="mt-2 flex flex-wrap gap-3">@foreach(\App\Models\MachinePlacementApplication::PRODUCT_PREFERENCES as $product)<label class="flex items-center gap-2 text-sm text-zinc-300"><input type="checkbox" name="preferred_products[]" value="{{ $product }}" @checked(in_array($product, old('preferred_products', $application?->preferred_products ?? []), true))>{{ ucfirst($product) }}</label>@endforeach</div></fieldset>
        <label class="field-label mt-6 block">Site photo (optional)<input class="field" type="file" name="image" accept="image/jpeg,image/png,image/webp"><span class="mt-1 block text-xs text-zinc-500">JPG, PNG, or WebP up to 5 MB. Stored in Cloudinary.</span></label>
        @if($application?->image_url)<div class="mt-3 flex items-center gap-3"><img src="{{ $application->image_url }}" alt="Current site" class="h-20 w-20 rounded-lg object-cover"><label class="text-sm text-zinc-300"><input type="checkbox" name="remove_image" value="1"> Remove current photo</label></div>@endif
        <div class="mt-7 border-t border-ink-500 pt-5"><p class="mb-3 text-xs text-zinc-400">Only a submitted request appears in Vendigo's admin review queue. All required site details must be filled to submit.</p><div class="flex flex-wrap justify-end gap-3"><a class="btn btn-dark" href="{{ route('applications.index') }}">Cancel</a><button class="btn btn-lime order-2" type="submit" name="intent" value="submit">Submit request</button><button class="btn btn-dark order-1" type="submit" name="intent" value="draft">Save draft</button></div></div>
    </div>
    <aside class="min-w-0"><div class="panel p-4"><h2 class="text-sm font-black text-white">Location preview</h2><p class="mt-1 text-xs text-zinc-400">An exact pin is optional. Vendigo will verify the entrance before installation.</p>
        @if($mapKey)
            <div data-machine-map data-map-key="{{ $mapKey }}" data-machine-name="{{ old('venue_name', $application?->venue_name ?? 'Proposed site') }}" data-address="{{ old('address', $application?->address ?? '') }} {{ old('city', $application?->city ?? '') }}" data-latitude="{{ old('latitude', $application?->latitude) }}" data-longitude="{{ old('longitude', $application?->longitude) }}" data-map-selected-message="Provisional pin selected. Save the draft to keep it." class="relative mt-4 overflow-hidden rounded-xl bg-ink-600">
                <div data-map-canvas class="h-64 w-full xl:h-80" role="region" aria-label="Proposed site map"></div><div data-map-loading class="absolute inset-0 flex items-center justify-center bg-ink-600 text-xs text-zinc-300">Loading map preview…</div>
            </div>
            <p class="mt-3 text-xs text-zinc-300" data-map-status role="status">{{ $application?->latitude ? 'Provisional applicant pin. Vendigo will verify it.' : 'Area overview only. Click the map to choose a provisional pin.' }}</p>
        @else
            <div class="mt-4 rounded-xl bg-ink-600 p-6 text-sm text-zinc-300">Map preview is unavailable. The written address is enough to submit a request.</div>
        @endif
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-1"><label class="field-label">Latitude (optional)<input class="field" type="number" step="any" min="-90" max="90" name="latitude" value="{{ old('latitude', $application?->latitude) }}"></label><label class="field-label">Longitude (optional)<input class="field" type="number" step="any" min="-180" max="180" name="longitude" value="{{ old('longitude', $application?->longitude) }}"></label></div>
    </div></aside>
</form>
@endsection
