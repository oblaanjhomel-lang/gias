<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * PUT /api/student/dtr/{date}: one day's AM / PM arrival and departure (HH:MM, 24-hour).
 * Each pair is both filled or both empty, at least one pair is filled, and
 * am_in < am_out ≤ pm_in < pm_out for the pairs present. The date range, the week's status and
 * the minutes cap are checked by DtrService.
 */
class SaveDtrEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role:student; DtrService resolves the student's own deployment
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['date' => $this->route('date')]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $time = ['nullable', 'date_format:H:i'];

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'am_in' => [...$time, 'required_with:am_out'],
            'am_out' => [...$time, 'required_with:am_in'],
            'pm_in' => [...$time, 'required_with:pm_out'],
            'pm_out' => [...$time, 'required_with:pm_in'],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $am = $this->filled('am_in');
                $pm = $this->filled('pm_in');

                if (! $am && ! $pm) {
                    $validator->errors()->add('am_in', 'Fill in the morning or the afternoon (arrival and departure).');

                    return;
                }
                if ($am && $this->input('am_in') >= $this->input('am_out')) {
                    $validator->errors()->add('am_out', 'Morning departure must be after morning arrival.');
                }
                if ($pm && $this->input('pm_in') >= $this->input('pm_out')) {
                    $validator->errors()->add('pm_out', 'Afternoon departure must be after afternoon arrival.');
                }
                if ($am && $pm && $this->input('am_out') > $this->input('pm_in')) {
                    $validator->errors()->add('pm_in', 'Afternoon arrival can’t be before morning departure.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.date_format' => 'Use a time like 08:00 (24-hour).',
            'date.date_format' => 'Use a date like 2026-11-17.',
            'am_in.required_with' => 'Fill in both morning times, or leave both empty.',
            'am_out.required_with' => 'Fill in both morning times, or leave both empty.',
            'pm_in.required_with' => 'Fill in both afternoon times, or leave both empty.',
            'pm_out.required_with' => 'Fill in both afternoon times, or leave both empty.',
        ];
    }
}
