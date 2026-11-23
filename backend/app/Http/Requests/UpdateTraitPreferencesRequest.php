<?php

namespace App\Http\Requests;

use App\Enums\PersonalityTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * {traits: [...]}: any of the five Big Five traits (informational only).
 */
class UpdateTraitPreferencesRequest extends FormRequest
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
            'traits' => ['present', 'array', 'max:5'],
            'traits.*' => ['string', 'distinct', Rule::in(PersonalityTrait::values())],
        ];
    }
}
