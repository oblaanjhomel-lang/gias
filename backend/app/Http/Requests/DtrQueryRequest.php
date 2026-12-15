<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Revision R5 DTR reads. Student list: ?week=N or ?month=YYYY-MM (one of them).
 * Monitoring list and every PDF: ?month=YYYY-MM (defaults to the current month).
 * Route scope (own deployment, policy) is checked before this runs.
 */
class DtrQueryRequest extends FormRequest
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
        $weekAllowed = $this->routeIs('student.dtr.index');

        return [
            'week' => $weekAllowed
                ? ['required_without:month', 'prohibits:month', 'integer', 'between:1,104']
                : ['prohibited'],
            'month' => [$weekAllowed ? 'required_without:week' : 'nullable', 'date_format:Y-m'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'month.date_format' => 'Use a month like 2026-11.',
        ];
    }
}
