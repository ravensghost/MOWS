<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a 6-digit TOTP authenticator code or single-use backup code
 * submitted during enrolment confirmation or login challenge verification.
 */
class TotpVerifyCodeRequest extends FormRequest
{
    /**
     * Route middleware and session challenge state govern access for both
     * authenticated enrolment confirmation and guest login challenges.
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
            'code' => ['required', 'string', 'min:6', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => lexicon(
                'msg_Security_TotpCodeRequired',
                'Please enter the 6-digit code from your authenticator app or a backup code.'
            ),
            'code.min' => lexicon(
                'msg_Security_TotpCodeMin',
                'Verification codes must be at least 6 characters.'
            ),
            'code.max' => lexicon(
                'msg_Security_TotpCodeMax',
                'Verification codes may not exceed 20 characters.'
            ),
        ];
    }
}
