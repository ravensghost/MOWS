<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for Folio scene-splitting (<hr> breaks into sequential scenes),
 * empty-fragment pruning, fallback behaviour, and per-scene word counting.
 */
class FolioSceneSplitterTest extends TestCase
{
    /**
     * Mirror the canonical scene-splitting pipeline used by FolioAuthoringController::storeFolio().
     *
     * @return array<int, string>
     */
    private function splitScenes(string $cleanHtml): array
    {
        $scenes = preg_split('/<hr\s*\/?>/i', $cleanHtml) ?: [];
        $scenes = array_values(array_filter(
            array_map('trim', $scenes),
            static fn (string $scene): bool => trim(strip_tags($scene)) !== ''
        ));

        if (empty($scenes)) {
            $scenes = [$cleanHtml];
        }

        return $scenes;
    }

    #[Test]
    public function splits_html_on_standard_self_closing_and_uppercase_hr_tags(): void
    {
        $html = '<p>Scene One: Bridge briefing.</p>'
            . '<hr>'
            . '<p>Scene Two: Engineering deck.</p>'
            . '<hr/>'
            . '<p>Scene Three: Cargo bay.</p>'
            . '<HR />'
            . '<p>Scene Four: Shuttle launch.</p>';

        $scenes = $this->splitScenes($html);

        $this->assertCount(4, $scenes);
        $this->assertSame('<p>Scene One: Bridge briefing.</p>', $scenes[0]);
        $this->assertSame('<p>Scene Two: Engineering deck.</p>', $scenes[1]);
        $this->assertSame('<p>Scene Three: Cargo bay.</p>', $scenes[2]);
        $this->assertSame('<p>Scene Four: Shuttle launch.</p>', $scenes[3]);
    }

    #[Test]
    public function prunes_empty_and_whitespace_only_fragments_between_hr_breaks(): void
    {
        $html = '<hr><p>   </p><hr><p>Only substantive scene.</p><hr>   <p></p>';

        $scenes = $this->splitScenes($html);

        $this->assertCount(1, $scenes);
        $this->assertSame('<p>Only substantive scene.</p>', $scenes[0]);
    }

    #[Test]
    public function returns_single_scene_unchanged_when_no_hr_break_is_present(): void
    {
        $html = '<p><strong>Captain\'s Log</strong></p><blockquote><p>All systems nominal.</p></blockquote>';

        $scenes = $this->splitScenes($html);

        $this->assertCount(1, $scenes);
        $this->assertSame($html, $scenes[0]);
    }

    #[Test]
    public function falls_back_to_original_payload_when_all_fragments_are_empty(): void
    {
        $html = '<hr><p>   </p><hr>';

        $scenes = $this->splitScenes($html);

        $this->assertCount(1, $scenes);
        $this->assertSame($html, $scenes[0]);
    }

    #[Test]
    public function calculates_accurate_stripped_word_counts_for_each_split_scene(): void
    {
        $html = '<p><strong>Red alert</strong> sounded across the deck.</p>'
            . '<hr>'
            . '<p>Shields up.</p>';

        $scenes = $this->splitScenes($html);

        $this->assertCount(2, $scenes);
        $this->assertSame(6, str_word_count(strip_tags($scenes[0])));
        $this->assertSame(2, str_word_count(strip_tags($scenes[1])));
    }
}