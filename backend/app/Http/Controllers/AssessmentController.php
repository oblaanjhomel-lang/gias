<?php

namespace App\Http\Controllers;

use App\Enums\AssessmentKind;
use App\Http\Requests\AssessmentListRequest;
use App\Http\Requests\ReorderAssessmentItemsRequest;
use App\Http\Requests\StoreAssessmentRequest;
use App\Http\Requests\UpdateAssessmentRequest;
use App\Http\Resources\AssessmentProgramStatusResource;
use App\Http\Resources\AssessmentResource;
use App\Http\Resources\AttemptResultRowResource;
use App\Http\Resources\PublishCheckResource;
use App\Models\Assessment;
use App\Models\Program;
use App\Services\AssessmentBuilderService;
use App\Services\AssessmentStatusService;
use App\Services\AttemptReviewService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Coordinator (own program) / admin: build, version and publish a program's tests.
 */
class AssessmentController extends Controller
{
    public function __construct(
        private readonly AssessmentBuilderService $builder,
        private readonly AttemptReviewService $review,
        private readonly AssessmentStatusService $status,
    ) {}

    public function index(AssessmentListRequest $request): AnonymousResourceCollection
    {
        return AssessmentResource::collection($this->builder->list(
            $request->user(),
            AssessmentKind::from($request->validated('kind')),
            $request->validated('program_id'),
        ));
    }

    public function store(StoreAssessmentRequest $request): AssessmentResource
    {
        return new AssessmentResource($this->builder->createDraft(
            $request->user(),
            AssessmentKind::from($request->validated('kind')),
            $request->validated('program_id'),
        ));
    }

    public function show(Request $request, Assessment $assessment): AssessmentResource
    {
        return new AssessmentResource($this->builder->show($request->user(), $assessment));
    }

    public function update(UpdateAssessmentRequest $request, Assessment $assessment): AssessmentResource
    {
        return new AssessmentResource($this->builder->updateSettings($request->user(), $assessment, $request->validated()));
    }

    public function reorder(ReorderAssessmentItemsRequest $request, Assessment $assessment): AssessmentResource
    {
        return new AssessmentResource($this->builder->reorder($request->user(), $assessment, $request->validated('item_ids')));
    }

    public function publishCheck(Request $request, Assessment $assessment): PublishCheckResource
    {
        return new PublishCheckResource($this->builder->publishCheck($request->user(), $assessment));
    }

    public function publish(Request $request, Assessment $assessment): AssessmentResource
    {
        return new AssessmentResource($this->builder->publish($request->user(), $assessment));
    }

    public function newVersion(Request $request, Assessment $assessment): AssessmentResource
    {
        return new AssessmentResource($this->builder->newVersion($request->user(), $assessment));
    }

    public function results(Request $request, Assessment $assessment): AnonymousResourceCollection
    {
        return AttemptResultRowResource::collection($this->review->results($request->user(), $assessment));
    }

    public function programStatus(Request $request, Program $program): AssessmentProgramStatusResource
    {
        return new AssessmentProgramStatusResource($this->status->forProgram($request->user(), $program));
    }
}
