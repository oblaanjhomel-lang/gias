<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A signed-in student's face enrolment (multipart): the selfie, the face template computed in
 * the browser (JSON string or array) and their consent.
 */
class SubmitFaceEnrolmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role middleware
    }

    protected function prepareForValidation(): void
    {
        $this->merge(self::decodedEmbedding($this, 'embedding'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::faceRules('photo', 'embedding', 'consent', required: true);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::faceMessages('photo', 'embedding', 'consent');
    }

    /**
     * Shared with StudentRegistrationRequest (where the face fields are optional together).
     *
     * @return array<string, mixed>
     */
    public static function faceRules(string $photo, string $embedding, string $consent, bool $required): array
    {
        $presence = fn (string $other) => $required ? ['required'] : ['nullable', "required_with:{$other}"];

        return [
            $photo => [
                ...$presence($embedding), 'file', 'mimes:jpg,jpeg', 'max:'.config('gias.face.photo_max_kb'),
                'dimensions:min_width=240,min_height=240',
            ],
            $embedding => [...$presence($photo), 'array', 'size:'.config('gias.face.embedding_length')],
            "{$embedding}.*" => ['required', 'numeric', 'between:-100,100'],
            // `accepted` runs even on a missing field, so without a selfie the field is skipped.
            $consent => $required ? ['accepted'] : ["exclude_without:{$photo}", 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function faceMessages(string $photo, string $embedding, string $consent): array
    {
        return [
            "{$photo}.required" => 'Take a selfie first.',
            "{$photo}.required_with" => 'Take a selfie first.',
            "{$photo}.dimensions" => 'The selfie is too small. Try again with the camera closer.',
            "{$embedding}.*" => 'The face could not be read. Take the selfie again.',
            "{$embedding}.required" => 'The face could not be read. Take the selfie again.',
            "{$embedding}.required_with" => 'The face could not be read. Take the selfie again.',
            "{$embedding}.size" => 'The face could not be read. Take the selfie again.',
            "{$embedding}.array" => 'The face could not be read. Take the selfie again.',
            "{$consent}.required" => 'Tick the box to agree, or skip the photo check-in.',
            "{$consent}.required_with" => 'Tick the box to agree, or skip the photo check-in.',
            "{$consent}.accepted" => 'Tick the box to agree, or skip the photo check-in.',
        ];
    }

    /**
     * Multipart forms send the template as a JSON string.
     *
     * @return array<string, mixed>
     */
    public static function decodedEmbedding(FormRequest $request, string $field): array
    {
        $value = $request->input($field);

        if (! is_string($value)) {
            return [];
        }

        $decoded = json_decode($value, true);

        return [$field => is_array($decoded) ? $decoded : $value];
    }
}
