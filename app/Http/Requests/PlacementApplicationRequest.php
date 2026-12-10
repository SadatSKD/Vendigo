<?php

namespace App\Http\Requests;

use App\Models\MachinePlacementApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlacementApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canApplyForMachine() === true;
    }

    public function rules(): array
    {
        return [
            'venue_name' => ['nullable', 'string', 'max:120'],
            'venue_type' => ['nullable', Rule::in(MachinePlacementApplication::VENUE_TYPES)],
            'address' => ['nullable', 'string', 'max:255'],
            'area' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            'floor_landmark' => ['nullable', 'string', 'max:160'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'site_contact_name' => ['nullable', 'string', 'max:120'],
            'site_contact_phone' => ['nullable', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'daily_visitors_band' => ['nullable', Rule::in(MachinePlacementApplication::VISITOR_BANDS)],
            'power_available' => ['nullable', Rule::in(['yes', 'no', 'unknown'])],
            'access_hours' => ['nullable', 'string', 'max:160'],
            'placement_notes' => ['nullable', 'string', 'max:3000'],
            'preferred_products' => ['nullable', 'array', 'max:5'],
            'preferred_products.*' => [Rule::in(MachinePlacementApplication::PRODUCT_PREFERENCES)],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_image' => ['sometimes', 'boolean'],
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
        ];
    }

    /** A draft can be incomplete. Submission must contain enough for a real site review. */
    public static function submissionRules(): array
    {
        return [
            'venue_name' => ['required', 'string', 'max:120'],
            'venue_type' => ['required', Rule::in(MachinePlacementApplication::VENUE_TYPES)],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'site_contact_name' => ['required', 'string', 'max:120'],
            'site_contact_phone' => ['required', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'daily_visitors_band' => ['required', Rule::in(MachinePlacementApplication::VISITOR_BANDS)],
            'power_available' => ['required', Rule::in(['yes', 'no', 'unknown'])],
            'access_hours' => ['required', 'string', 'max:160'],
        ];
    }
}
