{{-- resources/views/layouts/partials/header.blade.php --}}
<x-display type="banner"
    :sandbox="false"
    data-global-sync="header"
    :src="asset('skins/' . ($currentSkin ?? 'default') . '/images/site/logo.png')"
    :alt="lexicon('public_label_SiteTitle', $siteTitle ?? config('app.name', 'MOWS Engine'))"
    :title="lexicon('public_label_SiteTitle', $siteTitle ?? config('app.name', 'MOWS Engine'))"
    href="/"
    :tooltip="lexicon('tooltip_common_ReturnHome', 'Return to Home Page')" />