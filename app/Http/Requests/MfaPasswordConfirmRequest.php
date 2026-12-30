<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Requires current password re-confirmation before sensitive TOTP MFA
 * mutations (regenerating backup codes or disabling authenticator MFA).
 */
class MfaPasswordConfirmRequest extends FormRequest
{
    /**
     * Only authenticated members may confirm their password for MFA changes.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => lexicon(
                'msg_Security_CurrentPasswordRequired',
                'Please enter your current password to confirm this security change.'
            ),
            'current_password.current_password' => lexicon(
                'msg_Security_CurrentPasswordInvalid',
                'The current password you entered is incorrect.'
            ),
        ];
    }
}
