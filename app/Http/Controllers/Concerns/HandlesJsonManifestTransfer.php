<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared JSON manifest download helper strictly for Blank Core minimal primitives.
 *
 * Tier 2 Packages, Studios, and Modules must register drivers via `io_studio`
 * under the Zero Bespoke I/O Rule instead of using this trait.
 */
trait HandlesJsonManifestTransfer
{
    /**
     * Stream a pretty-printed JSON manifest download with safe headers.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function downloadJsonManifest(array $payload, string $filename): StreamedResponse
    {
        $safeFilename = basename(trim($filename));
        if (! str_ends_with(strtolower($safeFilename), '.json')) {
            $safeFilename .= '.json';
        }

        $encoded = (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response()->streamDownload(static function () use ($encoded): void {
            echo $encoded;
        }, $safeFilename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }
}
