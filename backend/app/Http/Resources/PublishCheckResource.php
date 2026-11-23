<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * {ok, checks: [{key, label, passed, detail}]} from AssessmentBuilderService::publishCheck.
 */
class PublishCheckResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ok' => $this->resource['ok'],
            'checks' => $this->resource['checks'],
        ];
    }
}
