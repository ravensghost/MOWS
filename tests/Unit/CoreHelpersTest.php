<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for Blank Core global helpers in app/helpers.php,
 * covering brand-agnostic helper_url()/helper_media_url() facades, SPM math,
 * and purify_html() Track 2 allowlist + XSS sanitisation parity.
 */
class CoreHelpersTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function helper_url_normalises_internal_paths_and_preserves_external_or_anchor_links(): void
    {
        $this->assertSame(url('/'), helper_url(''));
        $this->assertSame(url('/'), helper_url('/'));
        $this->assertSame(url('/admin/books'), helper_url('admin/books'));
        $this->assertSame(url('/admin/books'), helper_url('/admin/books'));
        $this->assertSame('#section-top', helper_url('#section-top'));
        $this->assertSame('https://example.test/docs', helper_url('https://example.test/docs'));
    }

    #[Test]
    public function helper_media_url_resolves_relative_paths_and_preserves_absolute_urls(): void
    {
        $this->assertSame('', helper_media_url(null));
        $this->assertSame('', helper_media_url('   '));
        $this->assertSame('/media/secure/portrait.webp', helper_media_url('/media/secure/portrait.webp'));
        $this->assertSame('https://cdn.example.test/avatar.webp', helper_media_url('https://cdn.example.test/avatar.webp'));
        $this->assertSame(asset('images/site/logo.webp'), helper_media_url('images/site/logo.webp'));
    }

    #[Test]
    public function calculate_spm_computes_standardised_publication_months(): void
    {
        $this->assertSame(0.0, calculate_spm(0));
        $this->assertSame(0.0, calculate_spm(-25));
        $this->assertSame(1.0, calculate_spm(500));
        $this->assertSame(2.5, calculate_spm(1250));
    }

    #[Test]
    public function purify_html_preserves_track_two_editor_seams_and_strips_unsafe_markup(): void
    {
        $dirty = '<p class="folio-transmission-sci-fi" style="color: #ffffff; background-image: url(javascript:alert(1));">'
            .'<span class="lexicon-tag" data-lexicon-lang="klingon" data-lexicon-register="formal" data-lexicon-translated="Hello" data-lexicon-font="Klingon">nuqneH</span>'
            .'<span data-roll-id="42" data-roll-formula="2d6" data-roll-result="5,6" data-roll-total="11" data-roll-signature="sig">11</span>'
            .'<span data-placeholder-type="persona" data-placeholder-key="commander">Cmdr</span>'
            .'</p>'
            .'<hr class="scene-split-marker">'
            .'<script>alert("xss")</script>';

        $clean = purify_html($dirty);

        $this->assertStringContainsString('folio-transmission-sci-fi', $clean);
        $this->assertStringContainsString('data-lexicon-lang="klingon"', $clean);
        $this->assertStringContainsString('data-roll-formula="2d6"', $clean);
        $this->assertStringContainsString('data-placeholder-type="persona"', $clean);
        $this->assertStringContainsString('data-placeholder-key="commander"', $clean);
        $this->assertStringContainsString('scene-split-marker', $clean);
        $this->assertStringContainsString('color: #ffffff', $clean);
        $this->assertStringNotContainsString('<script>', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringNotContainsString('background-image', $clean);
    }
}
