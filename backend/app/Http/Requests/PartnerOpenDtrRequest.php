<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/partner/dtr?deployment=ID: days in not-yet-countersigned weeks of the partner's
 * active interns (optionally one intern). Other sites' deployments simply match nothing.
 */
class PartnerOpenDtrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:partner; scoped to the partner's own site in DtrService
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'deployment' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
