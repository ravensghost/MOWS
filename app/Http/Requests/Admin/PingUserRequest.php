<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises administrative inactivity or LOA check-in pings.
 */
class PingUserRequest extends FormRequest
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

    protected function prepareForValidation(): void
    {
        if ($this->has('note') && $this->input('note') !== null) {
            $this->merge([
                'note' => trim((string) $this->input('note')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'context' => ['nullable', 'string', 'in:loa,inactivity'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'context.in' => lexicon('val_Users_PingContextInvalid', 'Ping context must be either loa or inactivity.'),
            'note.max' => lexicon('val_Users_PingNoteMax', 'Staff note must not exceed 500 characters.'),
        ];
    }
}
