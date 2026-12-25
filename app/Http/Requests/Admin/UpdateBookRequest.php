<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises updates to an existing Book record.
 */
class UpdateBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_books')
            || $user->can('manage_pages')
            || $user->can('access_admin');
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('book_title')) {
            $merge['book_title'] = trim((string) $this->input('book_title', ''));
        }

        if ($this->has('book_url') && $this->input('book_url') !== null) {
            $merge['book_url'] = trim((string) $this->input('book_url'));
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
            'book_title' => ['required', 'string', 'max:255'],
            'book_url' => ['nullable', 'string', 'max:255'],
            'grid_id' => ['nullable', 'exists:grids,id'],
            'is_published' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'book_title.required' => lexicon('val_Book_TitleRequired', 'Please enter a book title.'),
            'book_title.max' => lexicon('val_Book_TitleMax', 'The book title must not exceed 255 characters.'),
            'grid_id.exists' => lexicon('val_Book_GridExists', 'The selected grid layout could not be found.'),
        ];
    }
}
