<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and authorises Skin ZIP package uploads.
 */
class UploadThematicBindingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_thematic_bindings')
            || $user->can('manage_themes');
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'skin_package' => ['required', 'file', 'mimes:zip', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'skin_package.required' => lexicon('val_ThematicBindings_ZipRequired', 'Please select a skin ZIP package to upload.'),
            'skin_package.mimes' => lexicon('val_ThematicBindings_ZipMimes', 'The uploaded skin package must be a valid .zip archive.'),
            'skin_package.max' => lexicon('val_ThematicBindings_ZipMax', 'The skin package must not exceed 10 MB.'),
        ];
    }
}
