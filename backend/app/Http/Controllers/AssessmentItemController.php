<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveAssessmentItemRequest;
use App\Http\Resources\AssessmentResource;
use App\Models\Assessment;
use App\Models\AssessmentItem;
use App\Services\AssessmentBuilderService;
use Illuminate\Http\Request;

/**
 * Questions of a DRAFT test. Each write returns the whole test (items in order).
 */
class AssessmentItemController extends Controller
{
    public function __construct(private readonly AssessmentBuilderService $builder) {}

    public function store(SaveAssessmentItemRequest $request, Assessment $assessment): AssessmentResource
    {
        return new AssessmentResource($this->builder->addItem($request->user(), $assessment, $request->validated()));
    }

    public function update(SaveAssessmentItemRequest $request, AssessmentItem $item): AssessmentResource
    {
        return new AssessmentResource($this->builder->updateItem($request->user(), $item, $request->validated()));
    }

    public function destroy(Request $request, AssessmentItem $item): AssessmentResource
    {
        return new AssessmentResource($this->builder->deleteItem($request->user(), $item));
    }
}
