<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reopen a closed deployment for corrections (Revision R3).
 */
class ReopenDeploymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route `can:reopen,deployment`
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Give the reason for reopening; the partner and the admins see it.',
        ];
    }
}
