<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises staff-triggered Leave of Absence (LOA / ELOA) updates.
 */
class UpdateUserLoaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_users')
            || $user->can('access_admin');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'is_on_loa' => ['required', 'boolean'],
            'loa_return_date' => ['nullable', 'required_if:is_on_loa,1,true', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'is_on_loa.required' => lexicon('val_Users_LoaStatusRequired', 'Please specify the Leave of Absence status.'),
            'loa_return_date.required_if' => lexicon('val_Users_LoaReturnDateRequired', 'Please provide an expected return date when placing a member on LOA.'),
            'loa_return_date.date' => lexicon('val_Users_LoaReturnDateInvalid', 'Please provide a valid expected return date.'),
        ];
    }
}
