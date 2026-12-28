<?php

namespace App\Http\Controllers;

use App\Http\Requests\StartSchoolYearRequest;
use App\Http\Resources\SchoolYearOptionResource;
use App\Http\Resources\SchoolYearOverviewResource;
use App\Services\SchoolYearService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Admin: the current school year, past years, and starting a new one.
 */
class SchoolYearController extends Controller
{
    public function __construct(private readonly SchoolYearService $schoolYearService) {}

    public function index(): SchoolYearOverviewResource
    {
        return new SchoolYearOverviewResource($this->schoolYearService->overview());
    }

    /** The top bar's school year dropdown. */
    public function options(): AnonymousResourceCollection
    {
        return SchoolYearOptionResource::collection($this->schoolYearService->options());
    }

    public function store(StartSchoolYearRequest $request): SchoolYearOverviewResource
    {
        return new SchoolYearOverviewResource($this->schoolYearService->startAndDescribe(
            $request->user(),
            (int) $request->validated('ay_start'),
        ));
    }
}
