<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Folio;
use App\Models\Volume;
use Illuminate\Database\Eloquent\Collection;

/**
 * Exports MOWS Engine narrative Volumes and Folios into MediaWiki-compatible
 * wikitext archive pages.
 */
class WikiArchiveExportService
{
    /**
     * Export a Volume and its published Folios into a single MediaWiki story archive page.
     */
    public function exportVolumeToWikitext(Volume $volume): string
    {
        $volume->loadMissing([
            'shelf',
            'folios' => static function ($q): void {
                $q->where('folio_status', 'published')->orderBy('created_at', 'asc');
            },
            'folios.activePersona',
            'folios.personae',
        ]);

        $shelfTitle = $volume->shelf?->shelf_title ?? 'Campaign Archive';
        $synopsis = $this->htmlToWikitext($volume->volume_synopsis);

        $output = "= {$volume->volume_title} =\n"
            ."'''Shelf:''' {$shelfTitle}\n\n"
            .($synopsis !== '' ? "''{$synopsis}''\n\n" : '');

        /** @var Collection<int, Folio> $folios */
        $folios = $volume->folios;

        foreach ($folios as $idx => $folio) {
            $chapterNum = $idx + 1;
            $title = $folio->folio_title ?: "Folio #{$folio->id}";
            $location = $folio->scene_location ?: 'Unlisted Location';

            $icStamp = ($folio->ic_day !== null || ! empty($folio->ic_time))
                ? trim('Day '.($folio->ic_day ?? 1).(! empty($folio->ic_time) ? " — {$folio->ic_time}" : ''))
                : '';

            $timeline = $icStamp !== ''
                ? "{$icStamp} ({$folio->in_universe_date})"
                : $folio->in_universe_date;

            $authorPersona = $folio->activePersona?->persona_name ?? 'Narrator';

            $output .= "== {$chapterNum}. {$title} ==\n"
                ."* '''Location:''' {$location}\n"
                ."* '''Timeline:''' {$timeline}\n"
                ."* '''Lead Persona:''' {$authorPersona}\n\n"
                .$this->htmlToWikitext($folio->folio_text)."\n\n";
        }

        $output .= "[[Category:Volumes]]\n[[Category:{$shelfTitle}]]";

        return $output;
    }

    /**
     * Convert sanitised Folio/Volume HTML markup into clean MediaWiki wikitext.
     */
    public function htmlToWikitext(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $text = $html;

        // Convert headings (h1-h4)
        $text = (string) preg_replace('/<h1\b[^>]*>(.*?)<\/h1>/is', "\n= $1 =\n", $text);
        $text = (string) preg_replace('/<h2\b[^>]*>(.*?)<\/h2>/is', "\n== $1 ==\n", $text);
        $text = (string) preg_replace('/<h3\b[^>]*>(.*?)<\/h3>/is', "\n=== $1 ===\n", $text);
        $text = (string) preg_replace('/<h4\b[^>]*>(.*?)<\/h4>/is', "\n==== $1 ====\n", $text);

        // Convert inline formatting
        $text = (string) preg_replace('/<(?:strong|b)\b[^>]*>(.*?)<\/(?:strong|b)>/is', "'''$1'''", $text);
        $text = (string) preg_replace('/<(?:em|i)\b[^>]*>(.*?)<\/(?:em|i)>/is', "''$1''", $text);

        // Convert links and list items
        $text = (string) preg_replace('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', '[$1 $2]', $text);
        $text = (string) preg_replace('/<li\b[^>]*>(.*?)<\/li>/is', "* $1\n", $text);

        // Convert horizontal rules, line breaks, and paragraphs
        $text = (string) preg_replace('/<hr\s*\/?>/i', "\n----\n", $text);
        $text = (string) preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = (string) preg_replace('/<\/p>/i', "\n\n", $text);

        // Strip remaining tags, decode entities, and collapse excessive blank lines
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace("/\r\n|\r/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }
}
