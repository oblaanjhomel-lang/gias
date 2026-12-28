<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One choice of the school year dropdown (SchoolYearService::options()).
 */
class SchoolYearOptionResource extends JsonResource
{
    /**
     * @return array{ay_start: int, label: string, is_current: bool}
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
