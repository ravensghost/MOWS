<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

/**
 * Null-safe Track 2 Package plug-in contract for Core Module 8
 * (MediaStorageService & SecureMediaController).
 *
 * Allows active Packages to authorise private Dual-Zone media paths,
 * shield referenced media from the Orphaned Media Pruner, rewrite stored
 * database paths during legacy WebP batch conversion, and optionally
 * provide AI focal-point coordinates without Core importing AiCore.
 */
interface MediaGovernanceProvider
{
    /**
     * Evaluate whether the given user may access a private Dual-Zone media path.
     *
     * Return values:
     * - true: explicitly grant access
     * - false: explicitly deny access (overrides grants from other providers)
     * - null: abstain (this provider does not own or govern the path)
     */
    public function canAccessPrivatePath(?User $user, string $relativePath): ?bool;

    /**
     * Return relative media paths currently referenced by this package
     * so Core's Orphaned Media Pruner never deletes active package assets.
     *
     * @return list<string>
     */
    public function protectedMediaPaths(): array;

    /**
     * Rewrite stored database references when the Paced WebP Batch Converter
     * replaces a legacy raster image path with its new .webp path.
     *
     * @return int Number of database records updated by this provider.
     */
    public function rewriteMediaPathReferences(string $oldPath, string $newPath): int;

    /**
     * Optionally resolve a focal-point or smart-crop bounding box for an image
     * before deterministic resizing (e.g., provided by ai_image_studio).
     *
     * Return null when this provider does not supply focal-point coordinates.
     *
     * @param  array<string, mixed>  $context
     * @return array{x: int, y: int, width?: int, height?: int}|null
     */
    public function resolveFocalPoint(string $absolutePath, array $context = []): ?array;
}
