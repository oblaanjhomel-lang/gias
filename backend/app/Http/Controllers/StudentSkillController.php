<?php

namespace App\Http\Controllers;

use App\Http\Resources\SkillSelectionResource;
use App\Services\SkillService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in student's skill levels: read-only, from their submitted skills assessment.
 */
class StudentSkillController extends Controller
{
    public function __construct(private readonly SkillService $skillService) {}

    public function show(Request $request): AnonymousResourceCollection
    {
        return SkillSelectionResource::collection($this->skillService->studentSkills($request->user()));
    }
}
