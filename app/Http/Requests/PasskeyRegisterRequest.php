<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the browser WebAuthn attestation payload when an authenticated
 * member registers a new passkey.
 */
class PasskeyRegisterRequest extends FormRequest
{
    /**
     * Only authenticated members may register a passkey on their account.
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
            'passkey_label' => ['required', 'string', 'max:100'],
            'client_data_json' => ['required', 'string'],
            'attestation_object' => ['required', 'string'],
            'transports' => ['nullable', 'array', 'max:8'],
            'transports.*' => ['string', 'max:32'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'passkey_label.required' => lexicon(
                'msg_Security_PasskeyLabelRequired',
                'Please enter a name for this passkey (for example, Work Laptop or YubiKey).'
            ),
            'passkey_label.max' => lexicon(
                'msg_Security_PasskeyLabelMax',
                'Passkey names may not exceed 100 characters.'
            ),
            'client_data_json.required' => lexicon(
                'msg_Security_PasskeyPayloadInvalid',
                'The browser returned an incomplete passkey payload.'
            ),
            'attestation_object.required' => lexicon(
                'msg_Security_PasskeyPayloadInvalid',
                'The browser returned an incomplete passkey payload.'
            ),
        ];
    }
}
