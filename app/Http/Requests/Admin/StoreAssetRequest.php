<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises general site image asset uploads.
 */
class StoreAssetRequest extends FormRequest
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
            'file' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,webp,svg', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => lexicon('val_GeneralImage_FileRequired', 'Please select an asset file to upload.'),
            'file.mimes' => lexicon('val_GeneralImage_FileMimes', 'Only JPEG, PNG, GIF, WebP, and SVG image files are permitted.'),
            'file.max' => lexicon('val_GeneralImage_FileMax', 'The uploaded asset must not exceed 10 MB.'),
        ];
    }
}
