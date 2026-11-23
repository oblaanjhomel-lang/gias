<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetAttemptRequest;
use App\Http\Resources\AttemptReviewResource;
use App\Models\AssessmentAttempt;
use App\Services\AttemptReviewService;
use Illuminate\Http\Request;

/**
 * Coordinator (own program) / admin: review an attempt (correct answers visible) or reset it.
 */
class AssessmentAttemptReviewController extends Controller
{
    public function __construct(private readonly AttemptReviewService $review) {}

    public function show(Request $request, AssessmentAttempt $attempt): AttemptReviewResource
    {
        return new AttemptReviewResource($this->review->show($request->user(), $attempt));
    }

    public function reset(ResetAttemptRequest $request, AssessmentAttempt $attempt): AttemptReviewResource
    {
        return new AttemptReviewResource($this->review->reset($request->user(), $attempt, $request->validated('reason')));
    }
}
