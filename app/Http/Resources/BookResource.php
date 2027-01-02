<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Book;
use BackedEnum;
use Illuminate\Http\Request;

/**
 * Canonical snake_case JSON payload for Book records with ISO-8601 timestamps,
 * normalised book_url, and typed layout flags.
 *
 * @mixin Book
 */
final class BookResource extends BaseResource
{
    /**
     * Transform the Book resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $rawUrl = trim((string) ($this->book_url ?? '/'));
        $normalisedUrl = $rawUrl === '' || $rawUrl === '/' ? '/' : '/'.ltrim($rawUrl, '/');

        return [
            'id' => $this->id,
            'book_title' => $this->book_title,
            'book_url' => $normalisedUrl,
            'grid_id' => $this->grid_id,
            'is_published' => (bool) $this->is_published,
            'container_width' => $this->enumValue($this->container_width, 'default'),
            'nav_orientation' => $this->enumValue($this->nav_orientation, 'horizontal'),
            'dock_edge' => $this->enumValue($this->dock_edge, 'left'),
            'mobile_nav_mode' => $this->enumValue($this->mobile_nav_mode, 'drawer'),
            'drawer_button_pos' => $this->enumValue($this->drawer_button_pos, 'start'),
            'drawer_open_edge' => $this->enumValue($this->drawer_open_edge, 'left'),
            'settings' => $this->settings ?? [],
            'created_at' => $this->isoDate($this->created_at),
            'updated_at' => $this->isoDate($this->updated_at),
        ];
    }

    private function enumValue(mixed $value, string $default): string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        $string = trim((string) ($value ?? ''));

        return $string !== '' ? $string : $default;
    }
}
