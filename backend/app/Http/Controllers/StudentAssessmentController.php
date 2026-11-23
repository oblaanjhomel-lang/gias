<?php

namespace App\Http\Controllers;

use App\Enums\AssessmentKind;
use App\Http\Requests\SaveAnswerRequest;
use App\Http\Requests\StartAttemptRequest;
use App\Http\Resources\StudentAssessmentResultsResource;
use App\Http\Resources\StudentAttemptResource;
use App\Models\AssessmentAttempt;
use App\Services\AttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in student's tests. Responses go through StudentAttemptResource, which never
 * carries correct answers.
 */
class StudentAssessmentController extends Controller
{
    public function __construct(private readonly AttemptService $attempts) {}

    public function index(Request $request): StudentAttemptResource
    {
        return new StudentAttemptResource($this->attempts->overview($request->user()));
    }

    public function start(StartAttemptRequest $request, string $kind): JsonResponse
    {
        return (new StudentAttemptResource($this->attempts->start(
            $request->user(),
            AssessmentKind::from($kind),
            (bool) $request->validated('consent', false),
        )))->response()->setStatusCode(201);
    }

    public function show(Request $request, AssessmentAttempt $attempt): StudentAttemptResource
    {
        return new StudentAttemptResource($this->attempts->current($request->user(), $attempt));
    }

    public function answer(SaveAnswerRequest $request, AssessmentAttempt $attempt): StudentAttemptResource
    {
        return new StudentAttemptResource($this->attempts->answer(
            $request->user(),
            $attempt,
            (int) $request->validated('item_id'),
            $request->validated('option_id') !== null ? (int) $request->validated('option_id') : null,
            $request->validated('likert') !== null ? (int) $request->validated('likert') : null,
        ));
    }

    public function submit(Request $request, AssessmentAttempt $attempt): StudentAttemptResource
    {
        return new StudentAttemptResource($this->attempts->submit($request->user(), $attempt));
    }

    public function results(Request $request): StudentAssessmentResultsResource
    {
        return new StudentAssessmentResultsResource($this->attempts->results($request->user()));
    }
}
