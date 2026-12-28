<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\FakeGeocodingService;
use App\Services\GeocodingService;
use App\Services\IGeocodingService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Playwright runs (APP_ENV=e2e) never call Nominatim.
        $this->app->bind(
            IGeocodingService::class,
            $this->app->environment('e2e') ? FakeGeocodingService::class : GeocodingService::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Set-password / reset links open the SPA, not a Laravel view.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => config('app.frontend_url')
            .'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]));

        // {dean} / {coordinator} / {partner} / {student} only resolve users with that role; anything else is a 404.
        Route::bind('dean', fn (string $value) => $this->findUserWithRole($value, UserRole::Dean));
        Route::bind('coordinator', fn (string $value) => $this->findUserWithRole($value, UserRole::Coordinator));
        Route::bind('partner', fn (string $value) => $this->findUserWithRole($value, UserRole::Partner));
        Route::bind('student', fn (string $value) => $this->findUserWithRole($value, UserRole::Student));

        // GIAS Assistant (Module 11): messages per minute, per signed-in user.
        RateLimiter::for('assistant', fn (Request $request) => Limit::perMinute((int) config('gias.assistant.rate_per_minute', 10))
            ->by('assistant:'.($request->user()?->id ?? $request->ip()))
            ->response(fn () => response()->json(['message' => 'Too many messages. Wait a minute and try again.'], 429)));
    }

    private function findUserWithRole(string $id, UserRole $role): User
    {
        abort_unless(ctype_digit($id), 404);

        return User::query()->where('role', $role)->findOrFail((int) $id);
    }
}
