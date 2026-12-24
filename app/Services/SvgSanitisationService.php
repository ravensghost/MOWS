<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Validates and sanitises uploaded or on-disk SVG assets, blocking XXE
 * declarations, malformed XML, and unsafe markup via enshrined/svg-sanitize.
 */
class SvgSanitisationService
{
    /**
     * Determine whether an uploaded file is an SVG based on its extension or MIME type.
     */
    public function isSvg(UploadedFile $file): bool
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension === 'svg') {
            return true;
        }

        $mimeType = strtolower((string) ($file->getMimeType() ?: $file->getClientMimeType()));

        return str_contains($mimeType, 'svg');
    }

    /**
     * Validate and sanitise raw SVG markup, throwing a 422 ValidationException on malformed XML.
     *
     * @throws ValidationException
     */
    public function sanitiseString(string $rawSvg, string $field = 'file'): string
    {
        $trimmed = trim($rawSvg);
        if ($trimmed === '') {
            $this->rejectInvalidSvg($field);
        }

        // Reject XML external entity (XXE) declarations outright
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $trimmed)) {
            $this->rejectInvalidSvg($field);
        }

        // Verify strict well-formed XML and confirm the root element is <svg>
        $previousLibxmlState = libxml_use_internal_errors(true);
        libxml_clear_errors();

        $document = new DOMDocument;
        $loaded = $document->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xmlErrors = libxml_get_errors();

        libxml_clear_errors();
        libxml_use_internal_errors($previousLibxmlState);

        if (! $loaded || ! empty($xmlErrors) || ! $document->documentElement) {
            $this->rejectInvalidSvg($field);
        }

        if (strtolower((string) $document->documentElement->localName) !== 'svg') {
            $this->rejectInvalidSvg($field);
        }

        // Run enshrined/svg-sanitize (upstream library uses American spelling)
        $sanitizer = new Sanitizer;
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->minify(false);

        $cleanSvg = $sanitizer->sanitize($trimmed);

        if (! is_string($cleanSvg) || trim($cleanSvg) === '') {
            $this->rejectInvalidSvg($field);
        }

        return $cleanSvg;
    }

    /**
     * Read and sanitise an uploaded SVG file, returning safe XML ready to be written to disk.
     *
     * @throws ValidationException
     */
    public function sanitiseUploadedFile(UploadedFile $file, string $field = 'file'): string
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || ! is_file($realPath)) {
            $this->rejectInvalidSvg($field);
        }

        $rawSvg = (string) file_get_contents($realPath);

        return $this->sanitiseString($rawSvg, $field);
    }

    /**
     * Sanitise an existing SVG file on disk in place.
     *
     * @throws ValidationException
     */
    public function sanitiseFileInPlace(string $filePath, string $field = 'file'): void
    {
        if (! is_file($filePath)) {
            $this->rejectInvalidSvg($field);
        }

        $cleanSvg = $this->sanitiseString((string) File::get($filePath), $field);
        File::put($filePath, $cleanSvg);
    }

    /**
     * Recursively scan an extracted directory (such as a Skin ZIP) and sanitise every .svg file in place.
     *
     * @throws ValidationException
     */
    public function sanitiseDirectory(string $directory, string $field = 'skin_package'): int
    {
        if (! is_dir($directory)) {
            return 0;
        }

        $sanitisedCount = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'svg') {
                $this->sanitiseFileInPlace((string) $file->getRealPath(), $field);
                $sanitisedCount++;
            }
        }

        return $sanitisedCount;
    }

    /**
     * Reject malformed or unsafe SVG uploads with a canonical Laravel ValidationException (HTTP 422).
     *
     * @throws ValidationException
     */
    private function rejectInvalidSvg(string $field): never
    {
        throw ValidationException::withMessages([
            $field => [
                lexicon(
                    'msg_Security_InvalidSvg',
                    'The uploaded SVG file is malformed or contains unsafe XML and was rejected.'
                ),
            ],
        ]);
    }
}
