<?php

namespace App\Http\Requests;

use App\Models\Assessment;
use App\Models\AssessmentItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add or edit a question: {prompt, skill_id (this program's), options: [{label, is_correct}]
 * × 2–6, exactly one correct}.
 */
class SaveAssessmentItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function assessment(): Assessment
    {
        $item = $this->route('item');

        return $item instanceof AssessmentItem ? $item->assessment : $this->route('assessment');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:2000'],
            'skill_id' => [
                'required', 'integer',
                Rule::exists('skills', 'id')->where('program_id', $this->assessment()->program_id),
            ],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*.label' => ['required', 'string', 'max:500'],
            'options.*.is_correct' => ['required', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('options')) {
                return;
            }
            $correct = collect($this->input('options', []))->filter(fn ($o) => filter_var($o['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN))->count();
            if ($correct !== 1) {
                $validator->errors()->add('options', 'Mark exactly one option as the correct answer.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'skill_id.exists' => 'Choose a skill of this program.',
            'options.min' => 'Give at least 2 options.',
            'options.max' => 'Give at most 6 options.',
        ];
    }
}
