{{-- resources/views/layouts/partials/header.blade.php --}}
@php
    $resolvedSiteTitle = (string) ($siteTitle ?? config('app.name', 'MOWS Engine'));
    $resolvedSkinDir = (string) ($currentSkin ?? 'default');

    $showBanner = is_array($activeSkin ?? null)
        ? (bool) ($activeSkin['header_show_banner'] ?? true)
        : (bool) ($activeSkin?->header_show_banner ?? true);

    $showLogo = is_array($activeSkin ?? null)
        ? (bool) ($activeSkin['header_show_logo'] ?? true)
        : (bool) ($activeSkin?->header_show_logo ?? true);

    $showTitle = is_array($activeSkin ?? null)
        ? (bool) ($activeSkin['header_show_title'] ?? true)
        : (bool) ($activeSkin?->header_show_title ?? true);

    $returnHomeTooltip = trans()->has('common.return_home')
        ? __('common.return_home')
        : 'Return to Home Page';
@endphp

<x-banner-display
    data-global-sync="header"
    :url="asset('skins/' . $resolvedSkinDir . '/images/site/logo.png')"
    :alt="$resolvedSiteTitle"
    :title="$resolvedSiteTitle"
    href="/"
    :tooltip="$returnHomeTooltip"
    :show-banner="$showBanner"
    :show-logo="$showLogo"
    :show-title="$showTitle" />