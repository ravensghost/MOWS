<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared base JsonResource providing ISO-8601 date formatting and canonical
 * snake_case serialization for /api/* Sanctum endpoints.
 */
abstract class BaseResource extends JsonResource
{
    /**
     * Format a nullable date/Carbon instance as ISO-8601 for JSON payloads.
     */
    protected function isoDate(mixed $date): ?string
    {
        if ($date instanceof CarbonInterface) {
            return $date->toIso8601String();
        }

        if (is_string($date) && trim($date) !== '') {
            return $date;
        }

        return null;
    }

    /**
     * Default array representation; subclasses should override with explicit fields.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request);
    }
}
