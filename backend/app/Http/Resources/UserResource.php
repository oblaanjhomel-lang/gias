<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'status' => $this->status->value,
            'program' => $this->program ? [
                'id' => $this->program->id,
                'code' => $this->program->code,
                'name' => $this->program->name,
                'placement_method' => $this->program->placement_method->value,
            ] : null,
            'institute' => $this->institute ? [
                'id' => $this->institute->id,
                'code' => $this->institute->code,
                'name' => $this->institute->name,
            ] : null,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
