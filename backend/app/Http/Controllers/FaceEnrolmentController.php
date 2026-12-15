<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReturnFaceEnrolmentRequest;
use App\Http\Requests\SubmitFaceEnrolmentRequest;
use App\Http\Resources\FaceEnrolmentResource;
use App\Http\Resources\FaceEnrolmentSummaryResource;
use App\Models\FaceEnrolment;
use App\Services\FaceEnrolmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Photo check-in enrolment. Students manage their own; the admin and coordinators (own program,
 * via UserPolicy::manageStudent in the service) review.
 */
class FaceEnrolmentController extends Controller
{
    public function __construct(private readonly FaceEnrolmentService $faceEnrolments) {}

    // Student

    public function summary(Request $request): FaceEnrolmentSummaryResource
    {
        return new FaceEnrolmentSummaryResource($this->faceEnrolments->summary($request->user()));
    }

    public function submit(SubmitFaceEnrolmentRequest $request): JsonResponse
    {
        return (new FaceEnrolmentResource($this->faceEnrolments->submit(
            $request->user(),
            $request->file('photo'),
            $request->validated('embedding'),
        )))->response()->setStatusCode(201);
    }

    public function withdraw(Request $request): Response
    {
        $this->faceEnrolments->withdraw($request->user());

        return response()->noContent();
    }

    // Review

    public function queue(Request $request): AnonymousResourceCollection
    {
        return FaceEnrolmentResource::collection($this->faceEnrolments->queue($request->user()));
    }

    public function approve(Request $request, FaceEnrolment $faceEnrolment): FaceEnrolmentResource
    {
        return new FaceEnrolmentResource($this->faceEnrolments->approve($request->user(), $faceEnrolment));
    }

    public function return(ReturnFaceEnrolmentRequest $request, FaceEnrolment $faceEnrolment): FaceEnrolmentResource
    {
        return new FaceEnrolmentResource(
            $this->faceEnrolments->return($request->user(), $faceEnrolment, $request->validated('reason')),
        );
    }

    public function photo(Request $request, FaceEnrolment $faceEnrolment): StreamedResponse
    {
        return $this->faceEnrolments->photo($request->user(), $faceEnrolment);
    }
}
