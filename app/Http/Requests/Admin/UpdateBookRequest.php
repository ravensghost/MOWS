<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Book;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorises updates to an existing Book record along with its
 * normalised per-page layout flags and two-part access clearance.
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

        foreach (array_merge(array_keys(Book::LAYOUT_FLAG_RULES), ['access_clearance', 'required_permission']) as $attrKey) {
            if ($this->has($attrKey) && $this->input($attrKey) !== null) {
                $trimmed = trim((string) $this->input($attrKey));
                $merge[$attrKey] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'book_title' => ['required', 'string', 'max:255'],
            'book_url' => ['nullable', 'string', 'max:255'],
            'grid_id' => ['nullable', 'exists:grids,id'],
            'is_published' => ['nullable', 'boolean'],
            'expected_updated_at' => ['nullable', 'string', 'max:64'],
            'container_width' => ['nullable', 'string', Rule::in(Book::LAYOUT_FLAG_RULES['container_width'])],
            'nav_orientation' => ['nullable', 'string', Rule::in(Book::LAYOUT_FLAG_RULES['nav_orientation'])],
            'dock_edge' => ['nullable', 'string', Rule::in(Book::LAYOUT_FLAG_RULES['dock_edge'])],
            'mobile_nav_mode' => ['nullable', 'string', Rule::in(Book::LAYOUT_FLAG_RULES['mobile_nav_mode'])],
            'drawer_button_pos' => ['nullable', 'string', Rule::in(Book::LAYOUT_FLAG_RULES['drawer_button_pos'])],
            'drawer_open_edge' => ['nullable', 'string', Rule::in(Book::LAYOUT_FLAG_RULES['drawer_open_edge'])],
            'access_clearance' => ['nullable', 'string', Rule::in(Book::ACCESS_CLEARANCE_MODES)],
            'required_permission' => ['nullable', 'string', 'max:255'],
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
            'container_width.in' => lexicon('val_Book_ContainerWidthInvalid', 'Please select a valid container width.'),
            'nav_orientation.in' => lexicon('val_Book_NavOrientationInvalid', 'Please select a valid navigation orientation.'),
            'dock_edge.in' => lexicon('val_Book_DockEdgeInvalid', 'Please select a valid side dock edge.'),
            'mobile_nav_mode.in' => lexicon('val_Book_MobileNavModeInvalid', 'Please select a valid mobile navigation mode.'),
            'drawer_button_pos.in' => lexicon('val_Book_DrawerButtonPosInvalid', 'Please select a valid drawer button position.'),
            'drawer_open_edge.in' => lexicon('val_Book_DrawerOpenEdgeInvalid', 'Please select a valid drawer open edge.'),
            'access_clearance.in' => lexicon('val_Book_AccessClearanceInvalid', 'Please select a valid audience clearance.'),
        ];
    }
}
