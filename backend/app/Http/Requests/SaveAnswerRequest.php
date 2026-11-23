<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * {item_id, option_id} for a skills question, {item_id, likert 1–5} for a personality statement.
 * That the item and option belong to the attempt is checked in AttemptService.
 */
class SaveAnswerRequest extends FormRequest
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
            'item_id' => ['required', 'integer'],
            'option_id' => ['nullable', 'integer', 'required_without:likert'],
            'likert' => ['nullable', 'integer', 'between:1,5', 'required_without:option_id'],
        ];
    }
}
