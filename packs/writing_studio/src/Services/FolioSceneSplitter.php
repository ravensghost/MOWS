<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Splits sanitised Folio HTML into sequential scene fragments on <hr> dividers
 * and calculates plain-text word counts per scene.
 */
class FolioSceneSplitter
{
    /**
     * Split sanitised folio HTML into sequential scenes on <hr> breaks,
     * pruning empty or whitespace-only fragments while preserving a fallback.
     *
     * @return array<int, string>
     */
    public function split(string $cleanHtml): array
    {
        $scenes = preg_split('/<hr\s*\/?>/i', $cleanHtml) ?: [];
        $scenes = array_values(array_filter(
            array_map('trim', $scenes),
            static fn (string $scene): bool => trim(strip_tags($scene)) !== ''
        ));

        if (empty($scenes)) {
            return [$cleanHtml];
        }

        return $scenes;
    }

    /**
     * Count stripped plain-text words in a single folio scene fragment.
     */
    public function countWords(string $sceneHtml): int
    {
        return str_word_count(strip_tags($sceneHtml));
    }
}
