<?php

namespace App\Http\Requests;

use App\Services\PlacementPreferenceService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * {partner_ids: partner USER ids, first choice first; [] clears the choices}.
 */
class UpdatePlacementPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:student; the program's method is checked in PlacementPreferenceService
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'partner_ids' => ['present', 'array', 'max:'.PlacementPreferenceService::MAX_CHOICES],
            'partner_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'partner_ids.max' => 'Choose at most '.PlacementPreferenceService::MAX_CHOICES.' partners.',
            'partner_ids.*.distinct' => 'Choose each partner only once.',
        ];
    }
}
