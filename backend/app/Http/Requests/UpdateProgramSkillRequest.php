<?php

namespace App\Http\Requests;

use App\Models\Skill;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {name?, is_active?}: rename and / or (de)activate a program skill.
 */
class UpdateProgramSkillRequest extends FormRequest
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
        /** @var Skill $skill */
        $skill = $this->route('skill');

        return [
            'name' => [
                'sometimes', 'required', 'string', 'max:100',
                Rule::unique('skills', 'name')->where('program_id', $skill->program_id)->ignore($skill->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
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
