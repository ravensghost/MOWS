<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\RouteAlias;
use App\Services\RouteAliasService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates and authorises updates to an existing dynamic URL route alias.
 */
class UpdateRouteAliasRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        return $user->can('manage_table_of_contents')
            || $user->can('manage_configurations')
            || $user->hasRole('webmaster');
    }

    protected function prepareForValidation(): void
    {
        $canonical = trim((string) $this->input('canonical_path', ''));
        $alias = trim((string) $this->input('alias_path', ''));

        $this->merge([
            'canonical_path' => $canonical !== '' ? RouteAlias::normalisePath($canonical) : '',
            'alias_path' => $alias !== '' ? RouteAlias::normalisePath($alias) : '',
            'is_redirect_canonical' => $this->boolean('is_redirect_canonical', false),
            'is_active' => $this->boolean('is_active', true),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $routeAliasService = app(RouteAliasService::class);
        $routeAlias = $this->route('routeAlias');
        $ignoreId = $routeAlias instanceof RouteAlias ? $routeAlias->id : $routeAlias;

        return [
            'canonical_path' => [
                'required',
                'string',
                'max:255',
                static function (string $attribute, mixed $value, Closure $fail) use ($routeAliasService): void {
                    $path = (string) $value;
                    if ($path === '/' || $routeAliasService->isReservedPath($path)) {
                        $fail(lexicon(
                            'val_RouteAliases_CanonicalReserved',
                            'Reserved system paths and the root landing path cannot be aliased.'
                        ));
                    }
                },
            ],
            'alias_path' => [
                'required',
                'string',
                'max:255',
                'different:canonical_path',
                Rule::unique('route_aliases', 'alias_path')->ignore($ignoreId),
                static function (string $attribute, mixed $value, Closure $fail) use ($routeAliasService): void {
                    $path = (string) $value;
                    if ($path === '/' || $routeAliasService->isReservedPath($path)) {
                        $fail(lexicon(
                            'val_RouteAliases_AliasReserved',
                            'The alias path collides with a reserved system or authentication prefix.'
                        ));
                    }
                },
            ],
            'is_redirect_canonical' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'canonical_path.required' => lexicon('val_RouteAliases_CanonicalRequired', 'Please enter a canonical internal path.'),
            'alias_path.required' => lexicon('val_RouteAliases_AliasRequired', 'Please enter a display alias path.'),
            'alias_path.different' => lexicon('val_RouteAliases_AliasDifferent', 'The alias path must be different from the canonical path.'),
            'alias_path.unique' => lexicon('val_RouteAliases_AliasUnique', 'That alias path is already in use.'),
        ];
    }
}
