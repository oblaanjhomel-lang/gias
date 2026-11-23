<?php

namespace App\Http\Controllers;

use App\Http\Resources\HostingHistoryRowResource;
use App\Services\PartnerHostingHistoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The signed-in partner's hosting history: counts per academic term and program (Revision R3).
 */
class PartnerHostingHistoryController extends Controller
{
    public function __construct(private readonly PartnerHostingHistoryService $historyService) {}

    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $history = $this->historyService->history($request->user());

        return HostingHistoryRowResource::collection($history['rows'])->additional([
            'meta' => ['totals' => $history['totals'], 'terms' => PartnerHostingHistoryService::TERMS],
        ]);
    }
}
