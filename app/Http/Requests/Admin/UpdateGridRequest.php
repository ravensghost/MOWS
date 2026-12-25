<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises updates to an existing 12-column Hybrid Grid layout.
 */
class UpdateGridRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_books')
            || $user->can('manage_pages')
            || $user->can('manage_thematic_bindings')
            || $user->can('manage_themes')
            || $user->can('access_admin');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('grid_title')) {
            $merge['grid_title'] = trim((string) $this->input('grid_title', ''));
        }

        if ($this->has('grid_synopsis') && $this->input('grid_synopsis') !== null) {
            $merge['grid_synopsis'] = trim((string) $this->input('grid_synopsis'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'grid_title' => ['required', 'string', 'max:255'],
            'grid_synopsis' => ['nullable', 'string', 'max:255'],
            'grid_modules' => ['nullable', 'array'],
            'grid_modules.*.id' => ['nullable', 'integer'],
            'grid_modules.*.grid_module_title' => ['nullable', 'string', 'max:255'],
            'grid_modules.*.column_span' => ['nullable', 'integer', 'min:1', 'max:12'],
            'grid_modules.*.row_span' => ['nullable', 'integer', 'min:1', 'max:12'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'grid_title.required' => lexicon('val_Grid_TitleRequired', 'Please enter a grid title.'),
            'grid_title.max' => lexicon('val_Grid_TitleMax', 'The grid title must not exceed 255 characters.'),
            'grid_modules.*.column_span.min' => lexicon('val_Grid_ColumnSpanRange', 'Column span must be between 1 and 12.'),
            'grid_modules.*.column_span.max' => lexicon('val_Grid_ColumnSpanRange', 'Column span must be between 1 and 12.'),
            'grid_modules.*.row_span.min' => lexicon('val_Grid_RowSpanRange', 'Row span must be between 1 and 12.'),
            'grid_modules.*.row_span.max' => lexicon('val_Grid_RowSpanRange', 'Row span must be between 1 and 12.'),
        ];
    }
}
