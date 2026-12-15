<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'extensions:pdf,txt,md',
                'mimetypes:application/pdf,text/plain,text/markdown,text/x-markdown',
                'max:'.config('askdocs.uploads.max_kilobytes'),
            ],
            'title' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.extensions' => 'Upload a PDF, text (.txt) or Markdown (.md) file.',
            'file.mimetypes' => 'Upload a PDF, text (.txt) or Markdown (.md) file.',
        ];
    }
}
