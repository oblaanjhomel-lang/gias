<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * DeploymentClosureService::closeCheck(): each closing condition and whether "Close now" is allowed.
 */
class CloseCheckResource extends JsonResource
{
    /**
     * @return array{conditions: list<array{key: string, met: bool, detail: string}>, can_close_now: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'conditions' => array_map(fn (array $c) => [
                'key' => $c['key'],
                'met' => (bool) $c['met'],
                'detail' => $c['detail'],
            ], $this->resource['conditions']),
            'can_close_now' => (bool) $this->resource['can_close_now'],
        ];
    }
}
