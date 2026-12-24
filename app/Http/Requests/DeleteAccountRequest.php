<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises self-service GDPR account deletion requests.
 */
class DeleteAccountRequest extends FormRequest
{
    /**
     * Determine whether the current user is authorised to delete their account.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the account deletion request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'current_password'],
        ];
    }

    /**
     * Get localised validation error messages using the Lexicon Codex.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => lexicon(
                'val_Dashboard_DeletePasswordRequired',
                'Please enter your current password to confirm permanent account deletion.'
            ),
            'password.current_password' => lexicon(
                'val_Dashboard_DeletePasswordIncorrect',
                'The provided password does not match your current account password.'
            ),
        ];
    }
}
