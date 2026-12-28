<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * The partner directory is for admins and deans (403 for coordinators).
 */
class ReportRequest extends AnalyticsFilterRequest
{
    public function authorize(): bool
    {
        return $this->route('type') !== 'partners' || $this->user()?->role->isAdminLevel();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return parent::rules() + [
            'format' => ['required', Rule::in(['csv', 'pdf'])],
        ];
    }
}
