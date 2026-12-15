<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Services\FakeGeocodingService;
use App\Services\IGeocodingService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FakeGeocodingServiceTest extends TestCase
{
    public function test_the_e2e_environment_binds_the_fake_instead_of_nominatim(): void
    {
        $this->app['env'] = 'e2e';
        (new AppServiceProvider($this->app))->register();

        $this->assertInstanceOf(FakeGeocodingService::class, app(IGeocodingService::class));
    }

    public function test_it_returns_a_stable_point_inside_the_region_without_any_http_call(): void
    {
        Http::fake();
        $geocoder = new FakeGeocodingService;
        $box = config('gias.region_bounds');

        $point = $geocoder->geocode('Purok 3', 'Tagum City', 'Davao del Norte');

        $this->assertNotNull($point);
        $this->assertGreaterThanOrEqual($box['min_lat'], $point['lat']);
        $this->assertLessThanOrEqual($box['max_lat'], $point['lat']);
        $this->assertGreaterThanOrEqual($box['min_lng'], $point['lng']);
        $this->assertLessThanOrEqual($box['max_lng'], $point['lng']);

        // Same address with different spacing and case: same point. Another address: another point.
        $this->assertSame($point, $geocoder->geocode(' purok 3 ', 'TAGUM CITY', 'Davao del Norte'));
        $this->assertNotSame($point, $geocoder->geocode('Purok 4', 'Tagum City', 'Davao del Norte'));
        Http::assertNothingSent();
    }
}
