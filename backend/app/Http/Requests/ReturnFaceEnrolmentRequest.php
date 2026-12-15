<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReturnFaceEnrolmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role middleware + UserPolicy::manageStudent (in FaceEnrolmentService)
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
            'reason.required' => 'Give a reason; the student sees it.',
        ];
    }
}
