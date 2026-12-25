<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises updates to an existing Table of Contents navigation entry.
 */
class UpdateTableOfContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_table_of_contents')
            || $user->can('manage_navigation');
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'is_visible' => $this->boolean('is_visible', false),
        ];

        if ($this->has('destination_url') && $this->input('destination_url') !== null) {
            $merge['destination_url'] = trim((string) $this->input('destination_url'));
        }

        if ($this->input('group_sort_order') === null || $this->input('group_sort_order') === '') {
            $merge['group_sort_order'] = 0;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'parent_entry_id' => ['nullable', 'exists:table_of_contents,id'],
            'translation_code_key' => ['required', 'string', 'max:255'],
            'destination_url' => ['required', 'string', 'max:255'],
            'display_location' => ['required', 'string', 'exists:table_of_content_parameters,parameter_value'],
            'access_clearance' => ['required', 'string', 'exists:table_of_content_parameters,parameter_value'],
            'required_permission' => ['nullable', 'string', 'exists:permissions,name'],
            'window_target' => ['required', 'in:_self,_blank'],
            'entry_sort_order' => ['required', 'integer'],
            'group_title' => ['nullable', 'string', 'max:255'],
            'group_sort_order' => ['nullable', 'integer'],
            'is_visible' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'translation_code_key.required' => lexicon('val_TableOfContents_KeyRequired', 'Please enter a lexicon key for the navigation label.'),
            'destination_url.required' => lexicon('val_TableOfContents_UrlRequired', 'Please enter a destination URL.'),
            'display_location.required' => lexicon('val_TableOfContents_LocationRequired', 'Please select a display location.'),
            'access_clearance.required' => lexicon('val_TableOfContents_ClearanceRequired', 'Please select an access clearance level.'),
            'window_target.in' => lexicon('val_TableOfContents_WindowTargetInvalid', 'Window target must be either _self or _blank.'),
        ];
    }
}
