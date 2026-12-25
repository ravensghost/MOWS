<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises JSON language pack imports into the Lexicon Codex.
 */
class ImportSemanticLanguageRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_lexicon_codex')
            || $user->can('manage_lexicon')
            || $user->can('access_admin')
            || $user->can('access-admin');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('import_lang_code') && $this->input('import_lang_code') !== null) {
            $this->merge([
                'import_lang_code' => strtolower(trim((string) $this->input('import_lang_code'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'import_file' => ['required', 'file', 'mimes:json,txt', 'max:10240'],
            'import_lang_code' => ['nullable', 'string', 'max:10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'import_file.required' => lexicon('val_Lexicon_ImportFileRequired', 'Please select a JSON language file to import.'),
            'import_file.mimes' => lexicon('val_Lexicon_ImportFileMimes', 'The uploaded language file must be a valid JSON or text file.'),
            'import_file.max' => lexicon('val_Lexicon_ImportFileMax', 'The uploaded language file must not exceed 10 MB.'),
        ];
    }
}
