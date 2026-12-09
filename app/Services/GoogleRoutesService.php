<?php

namespace App\Services;

use App\Models\VendingMachine;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GoogleRoutesService
{
    /** Get one driving estimate. The demo key stays on the server. */
    public function estimate(?float $latitude, ?float $longitude, ?string $originAddress, VendingMachine $machine): array
    {
        $key = config('services.google_maps.demo_key');
        if (! $key) {
            throw new RuntimeException('Google routing is not configured.');
        }

        $destination = $machine->latitude !== null && $machine->longitude !== null
            ? ['location' => ['latLng' => ['latitude' => (float) $machine->latitude, 'longitude' => (float) $machine->longitude]]]
            : ['address' => $machine->location];
        $origin = $originAddress
            ? ['address' => $originAddress]
            : ['location' => ['latLng' => ['latitude' => $latitude, 'longitude' => $longitude]]];

        $response = Http::timeout(8)->withHeaders([
            'X-Goog-Api-Key' => $key,
            // One Google request supplies both the travel estimate and the route preview.
            'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline',
        ])->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
            'origin' => $origin,
            'destination' => $destination,
            'travelMode' => 'DRIVE',
        ]);

        if (! $response->successful() || ! $response->json('routes.0')) {
            throw new RuntimeException('Google could not calculate a route.');
        }

        $meters = (int) $response->json('routes.0.distanceMeters');
        $duration = (string) $response->json('routes.0.duration');
        $polyline = $response->json('routes.0.polyline.encodedPolyline');
        if ($meters < 0 || ! preg_match('/^\d+(?:\.\d+)?s$/', $duration)) {
            throw new RuntimeException('Google returned an incomplete route.');
        }

        return [
            'distance_km' => round($meters / 1000, 1),
            'duration_minutes' => (int) ceil((float) rtrim($duration, 's') / 60),
            // The browser decodes this path only when a map preview is available.
            'encoded_polyline' => is_string($polyline) && $polyline !== '' ? $polyline : null,
        ];
    }
}
