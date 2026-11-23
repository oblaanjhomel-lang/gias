<?php

namespace App\Http\Requests;

use App\Enums\AssessmentKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {kind, program_id?}: start a new draft (a clone of the published version, if any).
 */
class StoreAssessmentRequest extends FormRequest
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
            'kind' => ['required', Rule::enum(AssessmentKind::class)],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
        ];
    }
}
