<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRequiredHoursRequest;
use App\Http\Resources\ProgramResource;
use App\Models\Program;
use App\Services\ProgramService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProgramController extends Controller
{
    public function __construct(private readonly ProgramService $programService) {}

    /** GET /api/programs (public). */
    public function __invoke(): AnonymousResourceCollection
    {
        return ProgramResource::collection($this->programService->all());
    }

    /** GET /api/admin/programs: the programs the admin / dean manages. */
    public function managed(Request $request): AnonymousResourceCollection
    {
        return ProgramResource::collection($this->programService->managedBy($request->user()));
    }

    /** PUT /api/admin/programs/{program}/required-hours (admin; dean: own institute). */
    public function updateRequiredHours(UpdateRequiredHoursRequest $request, Program $program): ProgramResource
    {
        return new ProgramResource(
            $this->programService->updateRequiredHours($request->user(), $program, (int) $request->validated('required_ojt_hours')),
        );
    }
}
