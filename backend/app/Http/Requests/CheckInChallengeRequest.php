<?php

namespace App\Http\Requests;

use App\Models\DtrEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckInChallengeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:student; CheckInService resolves the student's own deployment
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'slot' => ['required', Rule::in(DtrEntry::TIME_FIELDS)],
        ];
    }
}
