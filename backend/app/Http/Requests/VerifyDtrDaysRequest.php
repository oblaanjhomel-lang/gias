<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/partner/interns/{deployment}/dtr/verify: one or more logged days (Y-m-d) to verify.
 * Site and status are checked by DtrService (another site: 403; closed / withdrawn: 404).
 */
class VerifyDtrDaysRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:partner; DtrService checks the intern is at the partner's site
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dates' => ['required', 'array', 'min:1', 'max:31'],
            'dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dates.required' => 'Choose at least one day to verify.',
            'dates.max' => 'Verify at most 31 days at a time.',
        ];
    }
}
