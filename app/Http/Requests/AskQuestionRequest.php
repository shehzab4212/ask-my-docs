<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AskQuestionRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:3', 'max:1000'],
            'document_ids' => ['sometimes', 'array', 'max:50'],
            'document_ids.*' => ['integer', 'distinct', 'exists:documents,id'],
        ];
    }

    /**
     * @return list<int>
     */
    public function documentIds(): array
    {
        return array_map('intval', array_values($this->validated('document_ids', [])));
    }
}
