<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Configuration;
use App\Models\LexiconCodex;
use App\Services\ThematicBindingCssParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit tests for ThematicBindingCssParser Custom Skin CSS preservation,
 * signed header offsets, relative url() sanitisation, and Core model booted() cache hooks.
 */
class ThematicBindingServiceTest extends TestCase
{
    use DatabaseTransactions;

    private ThematicBindingCssParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->parser = new ThematicBindingCssParser;
    }

    #[Test]
    public function compile_root_css_preserves_signed_header_offsets_and_custom_skin_css(): void
    {
        $usageMap = [
            '--theme-pos-logo-x' => ['_branding.css' => ['.site-logo']],
            '--theme-pos-title-y' => ['_branding.css' => ['.site-title']],
            '--theme-bg-image' => ['_base.css' => ['body']],
        ];

        $customCss = ".hero { background-image: url('/skins/default/images/bg.webp'); }\n"
            .".evil { background-image: url('https://tracker.example/pixel.png'); }";

        $compiled = $this->parser->compileRootCss([
            '--theme-pos-logo-x' => '-50px',
            '--theme-pos-title-y' => '+12px',
            '--theme-bg-image' => 'https://evil.example/track.png',
        ], $usageMap, $customCss, 'default');

        $this->assertStringContainsString('--theme-pos-logo-x: -50px;', $compiled);
        $this->assertStringContainsString('--theme-pos-title-y: +12px;', $compiled);
        $this->assertStringContainsString('--theme-bg-image: none;', $compiled);
        $this->assertStringContainsString(ThematicBindingCssParser::CUSTOM_CSS_BEGIN, $compiled);
        $this->assertStringContainsString("url('/skins/default/images/bg.webp')", $compiled);
        $this->assertStringNotContainsString('tracker.example', $compiled);
    }

    #[Test]
    public function configuration_and_lexicon_codex_booted_hooks_flush_caches_on_save(): void
    {
        Cache::forever(Configuration::CACHE_KEY, ['site_title' => 'Cached']);

        $config = Configuration::updateOrCreate(
            ['configuration_token' => 'test_booted_cache_key'],
            ['configuration_payload' => '1']
        );

        $this->assertNull(Cache::get(Configuration::CACHE_KEY));
        $config->delete();

        Cache::forever(LexiconCodex::CACHE_KEY_PREFIX.'gb', ['test_token' => 'Cached']);

        $lexicon = LexiconCodex::create([
            'semantic_token' => 'test_booted_lexicon_token',
            'prefix_group_title' => 'test',
            'group_title' => 'Test',
            'default_lexicon_string' => 'Booted Test',
            'translation_payloads' => ['gb' => 'Booted Test'],
        ]);

        $this->assertNull(Cache::get(LexiconCodex::CACHE_KEY_PREFIX.'gb'));
        $lexicon->delete();
    }
}
