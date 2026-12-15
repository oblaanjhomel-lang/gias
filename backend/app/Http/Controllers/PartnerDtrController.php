<?php

namespace App\Http\Controllers;

use App\Http\Requests\DtrQueryRequest;
use App\Http\Requests\FlagDtrDayRequest;
use App\Http\Requests\PartnerOpenDtrRequest;
use App\Http\Requests\VerifyDtrDaysRequest;
use App\Http\Resources\DtrEntryResource;
use App\Http\Resources\PartnerDtrDayResource;
use App\Models\Deployment;
use App\Services\DtrPdfService;
use App\Services\DtrService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * The hosting partner's view of their interns' Daily Time Records: the open days (optional daily
 * verification: verify / undo / flag) and the monthly PDF. Site and status checks (403 / 404)
 * and the countersigned-week lock (409) are in DtrService.
 */
class PartnerDtrController extends Controller
{
    public function __construct(
        private readonly DtrService $dtrService,
        private readonly DtrPdfService $pdfService,
    ) {}

    /** Days in not-yet-countersigned weeks of the partner's active interns, with counts. */
    public function index(PartnerOpenDtrRequest $request): AnonymousResourceCollection
    {
        $result = $this->dtrService->openDaysForPartner($request->user(), $request->integer('deployment') ?: null);

        return PartnerDtrDayResource::collection($result['entries'])->additional(['meta' => $result['meta']]);
    }

    public function verify(VerifyDtrDaysRequest $request, Deployment $deployment): AnonymousResourceCollection
    {
        return DtrEntryResource::collection($this->dtrService->verifyDays($request->user(), $deployment, $request->validated('dates')));
    }

    public function unverify(Request $request, Deployment $deployment, string $date): DtrEntryResource
    {
        return new DtrEntryResource($this->dtrService->unverifyDay($request->user(), $deployment, $date));
    }

    public function flag(FlagDtrDayRequest $request, Deployment $deployment, string $date): DtrEntryResource
    {
        return new DtrEntryResource($this->dtrService->flagDay($request->user(), $deployment, $date, $request->validated('note')));
    }

    /** Monthly DTR (PDF) while the deployment is active or completed. File response. */
    public function pdf(DtrQueryRequest $request, Deployment $deployment): Response
    {
        return $this->pdfService->forPartner($request->user(), $deployment, $request->validated('month'));
    }
}
