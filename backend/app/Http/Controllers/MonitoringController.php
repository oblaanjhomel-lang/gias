<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompleteDeploymentRequest;
use App\Http\Requests\MonitoringListRequest;
use App\Http\Requests\ReopenDeploymentRequest;
use App\Http\Resources\CloseCheckResource;
use App\Http\Resources\CloseImpactResource;
use App\Http\Resources\DeploymentDetailResource;
use App\Http\Resources\MonitoringRowResource;
use App\Models\Deployment;
use App\Services\DeploymentClosureService;
use App\Services\DeploymentMonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Coordinator (own program) / admin (all) deployment monitoring.
 */
class MonitoringController extends Controller
{
    public function __construct(
        private readonly DeploymentMonitoringService $monitoringService,
        private readonly DeploymentClosureService $closureService,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->monitoringService->summary($request->user())]);
    }

    public function index(MonitoringListRequest $request): AnonymousResourceCollection
    {
        $result = $this->monitoringService->list($request->user(), $request->validated());

        return MonitoringRowResource::collection($result['deployments'])->additional([
            'meta' => ['scope_total' => $result['scope_total']],
        ]);
    }

    public function show(Deployment $deployment): DeploymentDetailResource
    {
        return new DeploymentDetailResource($this->monitoringService->detail($deployment));
    }

    /** Would marking this deployment completed close it? Never writes. */
    public function closeImpact(Deployment $deployment): CloseImpactResource
    {
        return new CloseImpactResource($this->closureService->completionImpact($deployment));
    }

    public function complete(CompleteDeploymentRequest $request, Deployment $deployment): DeploymentDetailResource
    {
        return new DeploymentDetailResource($this->monitoringService->complete(
            $request->user(),
            $deployment,
            $request->boolean('force'),
            $request->validated('note'),
        ));
    }

    /** Revision R3: each closing condition, and whether "Close now" is allowed. */
    public function closeCheck(Deployment $deployment): CloseCheckResource
    {
        return new CloseCheckResource($this->closureService->closeCheck($deployment));
    }

    /** Revision R3: closed → completed, with a reason. */
    public function reopen(ReopenDeploymentRequest $request, Deployment $deployment): DeploymentDetailResource
    {
        return new DeploymentDetailResource(
            $this->monitoringService->reopen($request->user(), $deployment, $request->validated('reason')),
        );
    }

    /** Revision R3: close a completed deployment whose conditions already hold. */
    public function closeNow(Request $request, Deployment $deployment): DeploymentDetailResource
    {
        return new DeploymentDetailResource($this->monitoringService->closeNow($request->user(), $deployment));
    }
}
