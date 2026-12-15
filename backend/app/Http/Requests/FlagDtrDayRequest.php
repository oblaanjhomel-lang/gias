<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/partner/interns/{deployment}/dtr/{date}/flag: what the intern should fix on that day.
 */
class FlagDtrDayRequest extends FormRequest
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
            'note' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'note.required' => 'Tell the intern what to fix on this day.',
        ];
    }
}
