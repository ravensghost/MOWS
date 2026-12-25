<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises Global Configuration updates.
 */
class UpdateConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_configurations')
            || $user->can('manage_settings')
            || $user->can('access_admin')
            || $user->can('access-admin');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'settings' => ['nullable', 'array'],
            'configuration_token' => ['nullable', 'string', 'max:255'],
            'clear_secret' => ['nullable', 'boolean'],
            'rsv_r' => ['nullable', 'integer'],
            'rsv_s' => ['nullable', 'integer'],
            'rsv_v' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'settings.array' => lexicon('val_Configurations_SettingsArray', 'Configuration settings must be submitted as a valid key-value array.'),
            'configuration_token.max' => lexicon('val_Configurations_TokenMax', 'The configuration token must not exceed 255 characters.'),
        ];
    }
}
