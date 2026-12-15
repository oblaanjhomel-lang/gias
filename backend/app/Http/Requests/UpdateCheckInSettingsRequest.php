<?php

namespace App\Http\Requests;

use App\Services\CheckInSettingsService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCheckInSettingsRequest extends FormRequest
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
            'radius_m' => [
                'required', 'integer',
                'between:'.CheckInSettingsService::MIN_RADIUS_M.','.CheckInSettingsService::MAX_RADIUS_M,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'radius_m.between' => 'The check-in radius must be between :min and :max metres.',
        ];
    }
}
