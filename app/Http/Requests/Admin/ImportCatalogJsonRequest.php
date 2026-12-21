<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ImportCatalogJsonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('catalog.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['nullable', 'file', 'mimetypes:application/json,text/plain,text/json,application/octet-stream', 'max:10240'],
            'json_text' => ['nullable', 'string'],
            'update_existing' => ['nullable', 'boolean'],
        ];
    }
}
