<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything a STUDENT sees about their tests (overview, an attempt in progress, a start or
 * submit result). NEVER includes is_correct: the payload is scrubbed recursively, so a
 * correct-answer flag can't leak even if a service adds one by mistake.
 */
class StudentAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return self::scrub(is_array($this->resource) ? $this->resource : $this->resource->toArray());
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    public static function scrub(array $data): array
    {
        unset($data['is_correct']);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::scrub($value);
            }
        }

        return $data;
    }
}
