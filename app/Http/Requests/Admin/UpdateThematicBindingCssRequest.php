<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises active skin CSS variable and custom head injection updates.
 */
class UpdateThematicBindingCssRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_thematic_bindings')
            || $user->can('manage_themes');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'theme_vars' => ['nullable', 'array'],
            'custom_head_injection' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'theme_vars.array' => lexicon('val_ThematicBindings_ThemeVarsArray', 'Theme variables must be submitted as a valid key-value array.'),
        ];
    }
}
