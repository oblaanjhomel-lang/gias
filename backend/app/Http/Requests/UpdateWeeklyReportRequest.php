<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Report content: tasks and learnings only. Revision R5: the hours come from the week's DTR
 * entries; the server computes the period dates and total_hours, clients never send them.
 */
class UpdateWeeklyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route `can:manage,report`
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tasks' => ['required', 'string', 'min:20', 'max:2000'],
            'learnings' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tasks.min' => 'Describe your tasks in at least 20 characters.',
        ];
    }
}
