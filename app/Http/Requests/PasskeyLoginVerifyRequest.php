<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the browser WebAuthn assertion payload submitted during
 * passwordless passkey sign-in.
 */
class PasskeyLoginVerifyRequest extends FormRequest
{
    /**
     * Guests may submit a WebAuthn passkey assertion to sign in.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'credential_id' => ['required', 'string'],
            'client_data_json' => ['required', 'string'],
            'authenticator_data' => ['required', 'string'],
            'signature' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $incomplete = lexicon(
            'msg_Security_PasskeyPayloadInvalid',
            'The browser returned an incomplete passkey assertion.'
        );

        return [
            'credential_id.required' => $incomplete,
            'client_data_json.required' => $incomplete,
            'authenticator_data.required' => $incomplete,
            'signature.required' => $incomplete,
        ];
    }
}
