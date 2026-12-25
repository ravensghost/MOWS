<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises bulk or single-entry updates to the Lexicon Codex.
 */
class UpdateLexiconCodexRequest extends FormRequest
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
        if ($this->has('semantic_token') && $this->input('semantic_token') !== null) {
            $this->merge([
                'semantic_token' => trim((string) $this->input('semantic_token')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'lexicon_entries' => ['nullable', 'array'],
            'id' => ['nullable', 'integer', 'exists:lexicon_codex,id'],
            'semantic_token' => ['nullable', 'string', 'max:255'],
            'prefix_group_title' => ['nullable', 'string', 'max:255'],
            'group_title' => ['nullable', 'string', 'max:255'],
            'translation_payloads' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lexicon_entries.array' => lexicon('val_Lexicon_EntriesArray', 'Bulk lexicon entries must be submitted as a valid array.'),
            'semantic_token.max' => lexicon('val_Lexicon_TokenMax', 'The semantic token must not exceed 255 characters.'),
        ];
    }
}
