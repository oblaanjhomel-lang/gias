<?php

namespace App\Http\Controllers;

use App\Http\Requests\DtrQueryRequest;
use App\Http\Requests\SaveDtrEntryRequest;
use App\Http\Resources\DtrEntryResource;
use App\Services\DtrPdfService;
use App\Services\DtrService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * Revision R5: the signed-in student's own Daily Time Record ({date} = Y-m-d).
 */
class StudentDtrController extends Controller
{
    public function __construct(
        private readonly DtrService $dtrService,
        private readonly DtrPdfService $pdfService,
    ) {}

    /** ?week=N (with the week's report) or ?month=YYYY-MM (with the month's summary). */
    public function index(DtrQueryRequest $request): AnonymousResourceCollection
    {
        $result = $this->dtrService->forStudent($request->user(), $request->validated());

        return DtrEntryResource::collection($result['entries'])->additional(['meta' => $result['meta']]);
    }

    /** Create or update the day's entry. */
    public function update(SaveDtrEntryRequest $request): DtrEntryResource
    {
        return new DtrEntryResource($this->dtrService->upsertEntry($request->user(), $request->validated()));
    }

    public function destroy(Request $request, string $date): Response
    {
        $this->dtrService->deleteEntry($request->user(), $date);

        return response()->noContent();
    }

    /** File response, so no API Resource. */
    public function pdf(DtrQueryRequest $request): FileResponse
    {
        return $this->pdfService->forStudent($request->user(), $request->validated('month'));
    }
}
