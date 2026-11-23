<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Whether a pending action would close the deployment (DeploymentClosureService::*Impact()):
 * {would_close} plus, for weekly reports, {would_close_on_return, intern_name}.
 */
class CloseImpactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'would_close' => (bool) $this->resource['would_close'],
            ...array_key_exists('would_close_on_return', $this->resource)
                ? ['would_close_on_return' => (bool) $this->resource['would_close_on_return']]
                : [],
            ...array_key_exists('intern_name', $this->resource)
                ? ['intern_name' => $this->resource['intern_name']]
                : [],
        ];
    }
}
