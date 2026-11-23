<?php

namespace App\Http\Requests;

use App\Enums\AssessmentKind;
use App\Models\Assessment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Settings: title, instructions; skills only: time_limit_minutes (5–180 or null) and the level
 * bands (1–100, beginner < intermediate < advanced).
 */
class UpdateAssessmentRequest extends FormRequest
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
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'instructions' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'time_limit_minutes' => ['sometimes', 'nullable', 'integer', 'between:5,180'],
            'beginner_min' => ['sometimes', 'required', 'integer', 'between:1,100'],
            'intermediate_min' => ['sometimes', 'required', 'integer', 'between:1,100'],
            'advanced_min' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            /** @var Assessment $assessment */
            $assessment = $this->route('assessment');
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($assessment->kind === AssessmentKind::Personality
                && ($this->filled('time_limit_minutes') || $this->hasAny(['beginner_min', 'intermediate_min', 'advanced_min']))) {
                $validator->errors()->add('time_limit_minutes', 'The personality questionnaire has no time limit or level bands.');

                return;
            }

            $b = (int) $this->input('beginner_min', $assessment->beginner_min);
            $i = (int) $this->input('intermediate_min', $assessment->intermediate_min);
            $a = (int) $this->input('advanced_min', $assessment->advanced_min);
            if (! ($b < $i && $i < $a)) {
                $validator->errors()->add('intermediate_min', 'The bands must increase: Beginner < Intermediate < Advanced.');
            }
        }];
    }
}
