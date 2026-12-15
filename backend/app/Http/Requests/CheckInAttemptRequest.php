<?php

namespace App\Http\Requests;

use App\Models\DtrEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One photo check-in attempt (multipart): the challenge token, the selfie, its face template,
 * whether the liveness prompt was done in time, and the phone's position (optional: without it
 * the attempt is flagged for location).
 */
class CheckInAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:student
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SubmitFaceEnrolmentRequest::decodedEmbedding($this, 'embedding'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $face = SubmitFaceEnrolmentRequest::faceRules('photo', 'embedding', 'consent', required: true);

        return [
            'token' => ['required', 'string', 'max:100'],
            'slot' => ['required', Rule::in(DtrEntry::TIME_FIELDS)],
            'photo' => $face['photo'],
            'embedding' => $face['embedding'],
            'embedding.*' => $face['embedding.*'],
            'liveness_passed' => ['required', 'boolean'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SubmitFaceEnrolmentRequest::faceMessages('photo', 'embedding', 'consent');
    }
}
