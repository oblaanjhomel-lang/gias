<?php

namespace App\Http\Controllers;

use App\Http\Resources\PartnerDetailResource;
use App\Models\User;
use App\Services\PartnerDetailService;
use Illuminate\Http\Request;

/**
 * An Industry Partner's details page (who sees what: PartnerDetailService).
 */
class PartnerDetailController extends Controller
{
    public function __invoke(Request $request, User $partner, PartnerDetailService $details): PartnerDetailResource
    {
        return new PartnerDetailResource($details->show($request->user(), $partner));
    }
}
