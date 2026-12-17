<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * {ay_start}: the first calendar year of the new school year (2027 = AY 2027–2028). It must
 * come after the current one (checked in SchoolYearService).
 */
class StartSchoolYearRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:admin on the route
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ay_start' => ['required', 'integer', 'between:2000,2100'],
        ];
    }
}
