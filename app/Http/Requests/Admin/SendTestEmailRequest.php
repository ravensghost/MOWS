<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises diagnostic test email dispatches from Global Configurations.
 */
class SendTestEmailRequest extends FormRequest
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

    protected function prepareForValidation(): void
    {
        if ($this->has('test_email') && $this->input('test_email') !== null) {
            $this->merge([
                'test_email' => trim((string) $this->input('test_email')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'test_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'test_email.email' => lexicon('val_Configurations_TestEmailInvalid', 'Please enter a valid recipient email address.'),
            'test_email.max' => lexicon('val_Configurations_TestEmailMax', 'The recipient email address must not exceed 255 characters.'),
        ];
    }
}
