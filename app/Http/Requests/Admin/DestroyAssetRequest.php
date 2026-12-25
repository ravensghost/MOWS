<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises deletion of a general site image asset.
 */
class DestroyAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_thematic_bindings')
            || $user->can('manage_books')
            || $user->can('manage_themes')
            || $user->can('manage_pages')
            || $user->can('access_admin')
            || $user->can('access-admin');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'filename' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'filename.required' => lexicon('val_GeneralImage_FilenameRequired', 'Please specify the asset filename to delete.'),
        ];
    }
}
