<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * {item_id, option_id}. That the item belongs to the attempt and the option to the item is
 * checked in AttemptService (422).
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
            'option_id' => ['required', 'integer'],
        ];
    }
}
