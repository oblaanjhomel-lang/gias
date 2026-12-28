<?php

namespace App\Http\Requests;

use App\Enums\PlacementMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {placement_method, program_id?}. Coordinator: own program (program_id optional); admin:
 * program_id required (ProgramAccessService).
 */
class UpdatePlacementMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin,coordinator + ProgramAccessService in the service
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'placement_method' => ['required', Rule::enum(PlacementMethod::class)],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
        ];
    }
}
