<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Offline geocoder for the end-to-end (Playwright) environment, bound instead of Nominatim when
 * APP_ENV=e2e. Deterministic: the same address always gives the same point, within about 5 km
 * of Tagum City (inside config('gias.region_bounds')), so tests never call OpenStreetMap.
 */
class FakeGeocodingService implements IGeocodingService
{
    private const CENTER = ['lat' => 7.4478, 'lng' => 125.8078];

    private const SPREAD_DEGREES = 0.045;

    public function geocode(string $address, string $city, string $province): ?array
    {
        $key = Str::lower(collect([$address, $city, $province])->map(fn (string $part) => Str::squish($part))->implode('|'));
        $hash = hash('sha256', $key);

        return [
            'lat' => round(self::CENTER['lat'] + $this->offset(substr($hash, 0, 8)), 6),
            'lng' => round(self::CENTER['lng'] + $this->offset(substr($hash, 8, 8)), 6),
        ];
    }

    /** Maps 8 hex digits to −SPREAD..+SPREAD degrees. */
    private function offset(string $hex): float
    {
        return (hexdec($hex) / 0xFFFFFFFF * 2 - 1) * self::SPREAD_DEGREES;
    }
}
