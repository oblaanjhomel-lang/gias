<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * One GIAS Assistant message (Module 11). Ownership of conversation_id is checked in
 * AssistantService (another user's conversation answers 404).
 */
class SendAssistantMessageRequest extends FormRequest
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
        $max = (int) config('gias.assistant.max_input_chars');

        return [
            'conversation_id' => ['nullable', 'integer'],
            'message' => ['required', 'string', 'max:'.$max],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $max = (int) config('gias.assistant.max_input_chars');

        return [
            'message.required' => 'Write a message first.',
            'message.max' => "Keep your message under {$max} characters.",
        ];
    }
}
