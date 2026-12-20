<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests for global helper functions in app/helpers.php
 * (lexicon(), purify_html(), markdown(), lsv_rating(), rsv_rating(), and calculate_spm()).
 */
class HelpersTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('lexicon_codex');
        Cache::forget('configurations_global');
        App::setLocale('gb');
    }

    protected function tearDown(): void
    {
        Cache::forget('lexicon_codex');
        Cache::forget('configurations_global');
        App::setLocale('gb');

        parent::tearDown();
    }

    #[Test]
    public function lexicon_resolves_active_locale_case_insensitively_and_falls_back_cleanly(): void
    {
        Cache::forever('lexicon_codex', [
            'public_label_Roster' => [
                'default' => 'Default Roster',
                'payloads' => [
                    'gb' => 'Personae Roster',
                    'fr' => 'Liste des Personnages',
                ],
            ],
            'label_Test_GbFallback' => [
                'default' => 'Stored Default',
                'payloads' => [
                    'gb' => 'British English Label',
                ],
            ],
            'label_Test_EntryDefault' => [
                'default' => 'Stored Default Only',
                'payloads' => [],
            ],
            'label_Test_CallerDefault' => [
                'default' => '',
                'payloads' => [],
            ],
        ]);

        App::setLocale('fr');
        $this->assertSame('Liste des Personnages', lexicon('public_label_Roster', 'Fallback'));
        $this->assertSame('Liste des Personnages', lexicon('PUBLIC_LABEL_ROSTER', 'Fallback'));

        App::setLocale('de');
        $this->assertSame('British English Label', lexicon('label_Test_GbFallback', 'Caller Fallback'));
        $this->assertSame('Stored Default Only', lexicon('label_Test_EntryDefault', 'Caller Fallback'));
        $this->assertSame('Caller Fallback', lexicon('label_Test_CallerDefault', 'Caller Fallback'));
    }

    #[Test]
    public function purify_html_returns_empty_string_for_null_or_blank_input(): void
    {
        $this->assertSame('', purify_html(null));
        $this->assertSame('', purify_html('   '));
    }

    #[Test]
    public function purify_html_strips_scripts_and_preserves_safe_semantic_html(): void
    {
        $dirty = '<p>Hello <script>alert(1)</script><strong>world</strong></p>'
            . '<blockquote><p>Incoming transmission</p></blockquote>'
            . '<span>Qapla</span>';

        $clean = purify_html($dirty);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringContainsString('<strong>world</strong>', $clean);
        $this->assertStringContainsString('<blockquote><p>Incoming transmission</p></blockquote>', $clean);
        $this->assertStringContainsString('<span>Qapla</span>', $clean);
    }

    #[Test]
    public function purify_html_blocks_event_handlers_inside_html_tags(): void
    {
        $dirty = '<span onclick="steal()">Mae govannen</span>';

        $clean = purify_html($dirty);

        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringContainsString('Mae govannen', $clean);
    }

    #[Test]
    public function markdown_converts_gfm_and_sanitises_unsafe_links_and_scripts(): void
    {
        $this->assertSame('', markdown(null));
        $this->assertSame('', markdown(''));

        $rendered = markdown('**Bold** text and [bad](javascript:alert(1)) <script>evil()</script>');

        $this->assertStringContainsString('<strong>Bold</strong>', $rendered);
        $this->assertStringNotContainsString('javascript:', $rendered);
        $this->assertStringNotContainsString('<script', $rendered);
    }

    #[Test]
    public function lsv_rating_reads_and_clamps_maturity_ceilings_independently_of_rsv(): void
    {
        Cache::forever('configurations_global', [
            'rating_language_max' => '9',
            'rating_sex_max' => '-2',
            'rating_violence_max' => '2',
            'ai_policy_rating' => '1-2-3',
        ]);

        $this->assertSame('3-0-2', lsv_rating());
        $this->assertSame('3-0-2', ai_rating());

        Cache::forever('configurations_global', []);
        $this->assertSame('2-1-2', lsv_rating());
    }

    #[Test]
    public function rsv_rating_reads_clamps_and_normalises_ai_policy_ratings(): void
    {
        Cache::forever('configurations_global', [
            'ai_policy_rating' => '1-2-3',
            'rating_language_max' => '3',
        ]);
        $this->assertSame('1-2-3', rsv_rating());

        Cache::forever('configurations_global', [
            'ai_policy_rating' => '5-9-1',
        ]);
        $this->assertSame('3-3-1', rsv_rating());

        Cache::forever('configurations_global', [
            'ai_policy_rating' => 'malformed-rating',
        ]);
        $this->assertSame('0-0-0', rsv_rating());

        Cache::forever('configurations_global', []);
        $this->assertSame('0-0-0', rsv_rating());
    }

    #[Test]
    public function calculate_spm_computes_standardised_publication_months_accurately(): void
    {
        $this->assertSame(0.0, calculate_spm(0));
        $this->assertSame(0.0, calculate_spm(-250));
        $this->assertSame(0.0, calculate_spm(500, 0));
        $this->assertSame(1.0, calculate_spm(500));
        $this->assertSame(2.5, calculate_spm(1250));
        $this->assertSame(1.33, calculate_spm(400, 300));
    }
}