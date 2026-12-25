<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises updates to an existing Table of Contents parameter option.
 */
class UpdateTableOfContentParameterRequest extends FormRequest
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
        $parameterValue = trim((string) $this->input('parameter_value', ''));
        $rawTitle = $this->input('parameter_title');

        $this->merge([
            'parameter_mode' => trim((string) $this->input('parameter_mode', '')),
            'parameter_value' => $parameterValue,
            'parameter_title' => filled($rawTitle) ? trim((string) $rawTitle) : $parameterValue,
            'parameter_sort_order' => ($this->input('parameter_sort_order') === null || $this->input('parameter_sort_order') === '')
                ? 0
                : $this->input('parameter_sort_order'),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'parameter_mode' => ['required', 'string', 'max:50'],
            'parameter_value' => ['required', 'string', 'max:255'],
            'parameter_title' => ['nullable', 'string', 'max:255'],
            'parameter_sort_order' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parameter_mode.required' => lexicon('val_TableOfContents_ParameterModeRequired', 'Please select a parameter mode.'),
            'parameter_value.required' => lexicon('val_TableOfContents_ParameterValueRequired', 'Please enter a parameter value.'),
        ];
    }
}
