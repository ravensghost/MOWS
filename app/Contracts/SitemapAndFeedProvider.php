<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Typed interface for pluggable RSS/Atom and sitemap.xml registration.
 */
interface SitemapAndFeedProvider
{
    /**
     * Return sitemap URL entries.
     *
     * @return array<int, array<string, mixed>>
     */
    public function sitemapEntries(): array;

    /**
     * Return syndication feed items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function feedItems(): array;
}
