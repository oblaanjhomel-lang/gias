<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {name, program_id?}: program_id is required for an admin or dean; a coordinator adds to their own program.
 */
class StoreProgramSkillRequest extends FormRequest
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
        $programId = $this->user()->role->isAdminLevel() ? $this->input('program_id') : $this->user()->program_id;

        return [
            'program_id' => [Rule::requiredIf($this->user()->role->isAdminLevel()), 'nullable', 'integer', 'exists:programs,id'],
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('skills', 'name')->where('program_id', $programId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => 'This program already has a skill with this name.'];
    }
}
