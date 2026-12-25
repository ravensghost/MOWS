<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises initialising a new common or custom semantic language pack.
 */
class StoreSemanticLanguageRequest extends FormRequest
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
        $merge = [];

        if ($this->has('common_lang_code') && $this->input('common_lang_code') !== null) {
            $merge['common_lang_code'] = strtolower(trim((string) $this->input('common_lang_code')));
        }

        if ($this->has('custom_lang_code') && $this->input('custom_lang_code') !== null) {
            $merge['custom_lang_code'] = strtolower(trim((string) $this->input('custom_lang_code')));
        }

        if ($this->has('custom_lang_name') && $this->input('custom_lang_name') !== null) {
            $merge['custom_lang_name'] = trim((string) $this->input('custom_lang_name'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'lang_type' => ['required', 'in:common,custom'],
            'common_lang_code' => ['required_if:lang_type,common', 'nullable', 'string', 'max:5'],
            'custom_lang_code' => ['required_if:lang_type,custom', 'nullable', 'string', 'max:10'],
            'custom_lang_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lang_type.required' => lexicon('val_Lexicon_LangTypeRequired', 'Please choose a language pack mode.'),
            'lang_type.in' => lexicon('val_Lexicon_LangTypeInvalid', 'Language pack mode must be either common or custom.'),
            'common_lang_code.required_if' => lexicon('val_Lexicon_CommonCodeRequired', 'Please select a standard language code.'),
            'custom_lang_code.required_if' => lexicon('val_Lexicon_CustomCodeRequired', 'Please enter a custom language code.'),
        ];
    }
}
