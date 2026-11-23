<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * ?program_id= for the coordinator/admin Module 5R lists. Admins must name a program;
 * coordinators are held to their own (ProgramAccessService).
 */
class ProgramScopeRequest extends FormRequest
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
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
        ];
    }
}
