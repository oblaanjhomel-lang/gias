<?php

namespace App\Http\Controllers;

use App\Http\Requests\DtrQueryRequest;
use App\Http\Resources\DtrEntryResource;
use App\Models\Deployment;
use App\Services\DtrPdfService;
use App\Services\DtrService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revision R5: a deployment's monthly DTR for its coordinator (own program) or an admin
 * (routes pass `can:view,deployment`).
 */
class MonitoringDtrController extends Controller
{
    public function __construct(
        private readonly DtrService $dtrService,
        private readonly DtrPdfService $pdfService,
    ) {}

    public function index(DtrQueryRequest $request, Deployment $deployment): AnonymousResourceCollection
    {
        $result = $this->dtrService->forMonitoring($deployment, $request->validated('month'));

        return DtrEntryResource::collection($result['entries'])->additional(['meta' => $result['meta']]);
    }

    /** File response, so no API Resource. */
    public function pdf(DtrQueryRequest $request, Deployment $deployment): Response
    {
        return $this->pdfService->forMonitoring($deployment, $request->validated('month'));
    }
}
