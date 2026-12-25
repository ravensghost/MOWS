<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises per-book module configuration updates.
 */
class UpdateBookModuleConfigRequest extends FormRequest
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

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'book_config' => ['nullable', 'array'],
            'expected_updated_at' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'book_config.array' => lexicon('val_Book_ModuleConfigArray', 'Module configuration must be a valid key-value payload.'),
        ];
    }
}
