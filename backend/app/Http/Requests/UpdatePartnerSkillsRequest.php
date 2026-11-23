<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * ?program_id= plus {skills: [{skill_id, importance: 1 preferred | 2 required}]} for ONE accepted
 * program. An empty list clears that program's needs. Skills must belong to the program.
 */
class UpdatePartnerSkillsRequest extends FormRequest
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
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'skills' => ['present', 'array', 'max:50'],
            'skills.*.skill_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('skills', 'id')->where('is_active', true)->where('program_id', (int) $this->input('program_id')),
            ],
            'skills.*.importance' => ['required', 'integer', Rule::in([1, 2])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'skills.*.importance.in' => 'Importance must be 1 (preferred) or 2 (required).',
            'skills.*.skill_id.exists' => 'Choose an active skill of this program.',
        ];
    }
}
