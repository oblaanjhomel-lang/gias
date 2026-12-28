<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Support\SelectedSchoolYear;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an admin, dean or coordinator view a past school year: `X-School-Year: 2025` (AY 2025–2026)
 * on pages about students and their OJT. Past years are view only, so changes are refused.
 * The current (or a later) year, and other roles, get the normal page. After auth:sanctum.
 */
class ApplySchoolYear
{
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header(SelectedSchoolYear::HEADER);
        $role = $request->user()?->role;

        if ($header === null || ! ($role?->isAdminLevel() || $role === UserRole::Coordinator)) {
            return $next($request);
        }

        if (! preg_match('/^20\d{2}$/', $header)) {
            return response()->json(['message' => 'Choose a valid school year.'], 422);
        }

        $ayStart = (int) $header;
        if ($ayStart >= SelectedSchoolYear::currentAyStart()) {
            return $next($request);
        }

        if (! $request->isMethodSafe()) {
            return response()->json([
                'message' => SelectedSchoolYear::label($ayStart).' is view only. Go back to the current school year to make changes.',
            ], 409);
        }

        $request->attributes->set(SelectedSchoolYear::ATTRIBUTE, $ayStart);

        return $next($request);
    }
}
