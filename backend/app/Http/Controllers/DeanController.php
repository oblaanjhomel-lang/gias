<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Http\Requests\ListAccountsRequest;
use App\Http\Requests\StoreDeanRequest;
use App\Http\Requests\UpdateAccountStatusRequest;
use App\Http\Requests\UpdateDeanRequest;
use App\Http\Resources\DeanResource;
use App\Http\Resources\InstituteResource;
use App\Models\User;
use App\Services\DeanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Admin: Institute Dean accounts, and the institutes to choose from.
 */
class DeanController extends Controller
{
    public function __construct(private readonly DeanService $deanService) {}

    public function index(ListAccountsRequest $request): AnonymousResourceCollection
    {
        $result = $this->deanService->list($request->validated());

        return DeanResource::collection($result['deans'])->additional([
            'meta' => [
                'institutes_without_active_dean' => InstituteResource::collection(
                    $result['institutes_without_active_dean'],
                )->resolve($request),
            ],
        ]);
    }

    public function institutes(): AnonymousResourceCollection
    {
        return InstituteResource::collection($this->deanService->institutes());
    }

    public function store(StoreDeanRequest $request): DeanResource
    {
        return new DeanResource($this->deanService->create($request->validated()));
    }

    public function update(UpdateDeanRequest $request, User $dean): DeanResource
    {
        return new DeanResource($this->deanService->update($request->user(), $dean, $request->validated()));
    }

    public function updateStatus(UpdateAccountStatusRequest $request, User $dean): DeanResource
    {
        return new DeanResource($this->deanService->setStatus(
            $request->user(),
            $dean,
            $request->enum('status', UserStatus::class),
        ));
    }

    public function destroy(Request $request, User $dean): Response
    {
        $this->deanService->delete($request->user(), $dean);

        return response()->noContent();
    }
}
