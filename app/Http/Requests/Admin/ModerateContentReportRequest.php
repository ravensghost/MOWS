<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises staff moderation actions on a ContentReport.
 */
class ModerateContentReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_content_reports')
            || $user->can('access_admin')
            || $user->can('access-admin');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('resolution_notes') && $this->input('resolution_notes') !== null) {
            $this->merge([
                'resolution_notes' => trim((string) $this->input('resolution_notes')),
            ]);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'action' => [
                'required',
                'in:mark_reviewing,dismiss,quarantine,delete_content,lock_persona,mute_user,suspend_user',
            ],
            'mute_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
            'notify_reporter' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'action.required' => lexicon('val_Reports_ActionRequired', 'Please select a moderation action.'),
            'action.in' => lexicon('val_Reports_ActionInvalid', 'The selected moderation action is not valid.'),
            'mute_hours.min' => lexicon('val_Reports_MuteHoursRange', 'Mute duration must be between 1 and 720 hours.'),
            'mute_hours.max' => lexicon('val_Reports_MuteHoursRange', 'Mute duration must be between 1 and 720 hours.'),
        ];
    }
}
