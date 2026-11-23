<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * {consent?}: required (true) for the personality questionnaire, checked in AttemptService.
 */
class StartAttemptRequest extends FormRequest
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
            'consent' => ['sometimes', 'boolean'],
        ];
    }
}
