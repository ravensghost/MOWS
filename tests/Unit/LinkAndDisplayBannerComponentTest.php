<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zero-database unit tests verifying the 19th canonical Blade component (<x-link>)
 * and <x-display type="banner"> + the mandatory accessible :alt / :decorative contract.
 */
class LinkAndDisplayBannerComponentTest extends TestCase
{
    protected bool $seedMowsEnvironment = false;

    #[Test]
    public function link_component_renders_variants_tooltips_and_external_security_attributes(): void
    {
        $navHtml = Blade::render('<x-link href="/terms" variant="nav" icon="bi-file-text" tooltip="Read Terms">Terms</x-link>');
        $this->assertStringContainsString('href="/terms"', $navHtml);
        $this->assertStringContainsString('text-input-muted', $navHtml);
        $this->assertStringContainsString('bi-file-text', $navHtml);
        $this->assertStringContainsString('title="Read Terms"', $navHtml);
        $this->assertStringContainsString('aria-label="Read Terms"', $navHtml);
        $this->assertStringContainsString('x-tooltip=', $navHtml);
        $this->assertStringNotContainsString('target="_blank"', $navHtml);

        $extHtml = Blade::render('<x-link href="https://mows.download" :external="true" variant="muted">MOWS</x-link>');
        $this->assertStringContainsString('target="_blank"', $extHtml);
        $this->assertStringContainsString('rel="noopener noreferrer"', $extHtml);
        $this->assertStringContainsString('text-muted', $extHtml);
    }

    #[Test]
    public function display_banner_renders_header_branding_with_accessible_alt_and_decorative_support(): void
    {
        $html = Blade::render(
            '<x-display type="banner" :sandbox="false" src="/skins/default/images/site/logo.png" title="Station Alpha" href="/" tooltip="Return Home" />'
        );

        $this->assertStringContainsString('<header', $html);
        $this->assertStringContainsString('bg-banner-image', $html);
        $this->assertStringContainsString('src="/skins/default/images/site/logo.png"', $html);
        $this->assertStringContainsString('alt="Station Alpha"', $html);
        $this->assertStringContainsString('Station Alpha', $html);
        $this->assertStringContainsString('aria-label="Return Home"', $html);

        $decorativeHtml = Blade::render(
            '<x-display type="image" src="/images/site/ornament.webp" :decorative="true" />'
        );
        $this->assertStringContainsString('alt=""', $decorativeHtml);
        $this->assertStringContainsString('aria-hidden="true"', $decorativeHtml);
    }
}
