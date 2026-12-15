<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CheckInSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Photo check-in settings: one admin-set radius (metres) around the partner's pin.
 */
class CheckInSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->role(UserRole::Admin)->create();
    }

    public function test_admin_reads_the_default_radius(): void
    {
        $this->actingAs($this->admin, 'web')
            ->getJson('/api/admin/check-in-settings')
            ->assertOk()
            ->assertExactJson(['data' => [
                'radius_m' => 150,
                'min_radius_m' => 100,
                'max_radius_m' => 200,
                'default_radius_m' => 150,
                'updated_at' => CheckInSetting::sole()->updated_at->toIso8601String(),
                'updated_by' => null,
            ]]);
    }

    public function test_admin_changes_the_radius(): void
    {
        $this->actingAs($this->admin, 'web')
            ->putJson('/api/admin/check-in-settings', ['radius_m' => 200])
            ->assertOk()
            ->assertJsonPath('data.radius_m', 200)
            ->assertJsonPath('data.updated_by', $this->admin->name);

        $this->getJson('/api/admin/check-in-settings')->assertJsonPath('data.radius_m', 200);

        $settings = CheckInSetting::sole();
        $this->assertSame(200, $settings->radius_m);
        $this->assertSame($this->admin->id, $settings->updated_by);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidRadii(): array
    {
        return [
            'missing' => [null],
            'below 100 m' => [99],
            'above 200 m' => [201],
            'not a whole number' => [150.5],
            'not a number' => ['far'],
        ];
    }

    #[DataProvider('invalidRadii')]
    public function test_the_radius_must_be_a_whole_number_from_100_to_200_metres(mixed $radius): void
    {
        $this->actingAs($this->admin, 'web')
            ->putJson('/api/admin/check-in-settings', ['radius_m' => $radius])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('radius_m');

        $this->assertSame(150, CheckInSetting::sole()->radius_m);
    }

    public function test_the_boundaries_are_allowed(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->putJson('/api/admin/check-in-settings', ['radius_m' => 100])->assertOk()->assertJsonPath('data.radius_m', 100);
        $this->putJson('/api/admin/check-in-settings', ['radius_m' => 200])->assertOk()->assertJsonPath('data.radius_m', 200);
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function nonAdminRoles(): array
    {
        return [
            'coordinator' => [UserRole::Coordinator],
            'partner' => [UserRole::Partner],
            'student' => [UserRole::Student],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_the_admin_can_read_or_change_the_radius(UserRole $role): void
    {
        $this->actingAs(User::factory()->role($role)->create(), 'web');

        $this->getJson('/api/admin/check-in-settings')->assertForbidden();
        $this->putJson('/api/admin/check-in-settings', ['radius_m' => 120])->assertForbidden();

        $this->assertSame(150, CheckInSetting::sole()->radius_m);
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/admin/check-in-settings')->assertUnauthorized();
        $this->putJson('/api/admin/check-in-settings', ['radius_m' => 120])->assertUnauthorized();
    }
}
