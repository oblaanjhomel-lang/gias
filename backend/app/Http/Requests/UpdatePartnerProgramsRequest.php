<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * {program_ids: [...]}: the programs a partner accepts interns from (may be empty).
 */
class UpdatePartnerProgramsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'program_ids' => ['present', 'array'],
            'program_ids.*' => ['integer', 'distinct', 'exists:programs,id'],
        ];
    }
}
