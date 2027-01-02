<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ThematicBinding;
use Illuminate\Http\Request;

/**
 * Canonical JSON payload for ThematicBinding records including per-skin
 * header visibility booleans and ISO-8601 timestamps.
 *
 * @mixin ThematicBinding
 */
final class ThematicBindingResource extends BaseResource
{
    /**
     * Transform the ThematicBinding resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'binding_title' => $this->binding_title,
            'directory_name' => $this->directory_name,
            'package_version' => $this->package_version,
            'is_active' => (bool) $this->is_active,
            'is_global_default' => (bool) $this->is_global_default,
            'header_show_banner' => (bool) ($this->header_show_banner ?? true),
            'header_show_logo' => (bool) ($this->header_show_logo ?? true),
            'header_show_title' => (bool) ($this->header_show_title ?? true),
            'settings' => $this->settings ?? [],
            'created_at' => $this->isoDate($this->created_at),
            'updated_at' => $this->isoDate($this->updated_at),
        ];
    }
}
