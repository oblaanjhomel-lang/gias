<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveAnswerRequest;
use App\Http\Resources\StudentAssessmentResultsResource;
use App\Http\Resources\StudentAttemptResource;
use App\Models\AssessmentAttempt;
use App\Services\AttemptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in student's skills assessment. Responses go through StudentAttemptResource, which
 * never carries correct answers.
 */
class StudentAssessmentController extends Controller
{
    public function __construct(private readonly AttemptService $attempts) {}

    public function index(Request $request): StudentAttemptResource
    {
        return new StudentAttemptResource($this->attempts->overview($request->user()));
    }

    public function start(Request $request): JsonResponse
    {
        return (new StudentAttemptResource($this->attempts->start($request->user())))->response()->setStatusCode(201);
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
            (int) $request->validated('option_id'),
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
