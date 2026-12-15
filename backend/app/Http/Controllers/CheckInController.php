<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckInAttemptRequest;
use App\Http\Requests\CheckInChallengeRequest;
use App\Http\Resources\CheckInAttemptResource;
use App\Http\Resources\CheckInTodayResource;
use App\Models\DtrCheckIn;
use App\Services\CheckInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photo check-in for the signed-in student's own deployment (role:student), and the check-in
 * photos for the hosting partner (role:partner).
 */
class CheckInController extends Controller
{
    public function __construct(private readonly CheckInService $checkIns) {}

    public function today(Request $request): CheckInTodayResource
    {
        return new CheckInTodayResource($this->checkIns->today($request->user()));
    }

    public function challenge(CheckInChallengeRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->checkIns->challenge(
            $request->user(),
            $request->validated('slot'),
            $request->userAgent(),
        )], 201);
    }

    /** Partner: a check-in photo of one of their interns. */
    public function photo(Request $request, DtrCheckIn $checkIn): StreamedResponse
    {
        return $this->checkIns->photoForPartner($request->user(), $checkIn);
    }

    public function attempt(CheckInAttemptRequest $request): JsonResponse
    {
        $result = $this->checkIns->attempt(
            $request->user(),
            $request->safe()->except('photo'),
            $request->file('photo'),
            $request->userAgent(),
        );

        return (new CheckInAttemptResource($result['attempt']))
            ->additional(['meta' => [
                'kept' => new CheckInAttemptResource($result['kept']),
                'window_ends_at' => $result['window_ends_at'],
            ]])
            ->response()
            ->setStatusCode(201);
    }
}
