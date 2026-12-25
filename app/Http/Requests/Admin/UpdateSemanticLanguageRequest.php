<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises renaming a semantic language pack's display label.
 */
class UpdateSemanticLanguageRequest extends FormRequest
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
        $this->merge([
            'lang_code' => strtolower(trim((string) $this->input('lang_code', ''))),
            'lang_label' => trim((string) $this->input('lang_label', '')),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'lang_code' => ['required', 'string'],
            'lang_label' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lang_code.required' => lexicon('val_Lexicon_LangCodeRequired', 'Please specify a language code.'),
            'lang_label.required' => lexicon('val_Lexicon_LangLabelRequired', 'Please enter a display name for the language.'),
        ];
    }
}
