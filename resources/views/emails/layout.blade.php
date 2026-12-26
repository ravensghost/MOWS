{{-- resources/views/emails/layout.blade.php --}}
@php
    $appName = (string) config('app.name', 'MOWS Engine');$siteUrl = function_exists('helper_url') ? helper_url('/') : url('/');

    // Default email-safe 6-digit #RRGGBB palette
    $palette = [
        'bg' => '#111827',
        'panel' => '#1F2937',
        'panel_sub' => '#162032',
        'border' => '#374151',
        'heading' => '#FFFFFF',
        'text' => '#F3F4F6',
        'muted' => '#9CA3AF',
        'accent' => '#3B82F6',
        'btn_text' => '#FFFFFF',
    ];

    // Helper: normalise any #RGB, #RRGGBB, or #RRGGBBAA hex string to strictly 6-digit #RRGGBB
    $toEmailHex = static function (?string $raw, string$fallback): string {
        $clean = trim((string)$raw);
        if (preg_match('/^#([0-9a-fA-F]{6})([0-9a-fA-F]{2})?$/', $clean,$m)) {
            return '#'.strtoupper($m[1]);
        }
        if (preg_match('/^#([0-9a-fA-F]{3})$/', $clean,$m)) {
            return '#'.strtoupper($m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2]);
        }

        return $fallback;
    };

    // Optionally map active skin --theme-* tokens into 6-digit #RRGGBB colours (crash-proof)
    try {
        $cachedSkin = \Illuminate\Support\Facades\Cache::get(\App\Models\ThematicBinding::CACHE_KEY);$skinDir = is_array($cachedSkin) ? (string) ($cachedSkin['directory_name'] ?? 'default') : 'default';
        $themeCssPath = public_path('skins/'.$skinDir.'/css/theme.css');

        if (is_file($themeCssPath)) {$css = (string) file_get_contents($themeCssPath);$extractVar = static function (string $varName) use ($css): ?string {
                if (preg_match('/'.preg_quote($varName, '/').'\s*:\s*([^;]+);/i', $css,$match)) {
                    return trim($match[1]);
                }

                return null;
            };

            $palette['bg'] = $toEmailHex($extractVar('--theme-bg'), $palette['bg']);$palette['panel'] = $toEmailHex($extractVar('--theme-bg-panel-colour'), $palette['panel']);$palette['panel_sub'] = $toEmailHex($extractVar('--theme-bg-panel-sub-colour'), $palette['panel_sub']);$palette['border'] = $toEmailHex($extractVar('--theme-border-colour'), $palette['border']);$palette['heading'] = $toEmailHex($extractVar('--theme-text-h'), $palette['heading']);$palette['text'] = $toEmailHex($extractVar('--theme-text-p'), $palette['text']);$palette['muted'] = $toEmailHex($extractVar('--theme-text-muted'), $palette['muted']);$palette['accent'] = $toEmailHex($extractVar('--theme-text-accent') ?? $extractVar('--theme-bg-primary-colour'),$palette['accent']);
        }
    } catch (\Throwable) {
        // Keep safe default palette on any filesystem or cache error
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale() ?: 'en') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', $appName)</title>
</head>
<body style="margin: 0; padding: 0; background-color: {{ $palette['bg'] }}; color: {{$palette['text'] }}; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; line-height: 1.6; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%;">
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: {{ $palette['bg'] }}; width: 100%; border-collapse: collapse;">
        <tr>
            <td align="center" style="padding: 24px 12px;">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="600" style="width: 100%; max-width: 600px; background-color: {{ $palette['panel'] }}; border: 1px solid {{$palette['border'] }}; border-radius: 8px; border-collapse: separate; overflow: hidden;">
                    <!-- Header -->
                    <tr>
                        <td style="padding: 20px 24px; border-bottom: 1px solid {{ $palette['border'] }}; background-color: {{$palette['panel_sub'] }};">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse: collapse;">
                                <tr>
                                    <td align="left" style="font-size: 18px; font-weight: 700; color: {{ $palette['heading'] }}; line-height: 1.3;">
                                        @yield('heading', $appName)
                                    </td>
                                    <td align="right" style="font-size: 12px; color: {{ $palette['muted'] }}; white-space: nowrap; padding-left: 12px;">
                                        {{ $appName }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding: 24px; font-size: 14px; color: {{ $palette['text'] }}; line-height: 1.6;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- Optional Action Bar -->
                    @hasSection('action')
                        <tr>
                            <td style="padding: 0 24px 24px 24px;">
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse: collapse; border-top: 1px solid {{ $palette['border'] }};">
                                    <tr>
                                        <td style="padding-top: 16px;">
                                            @yield('action')
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 14px 24px; border-top: 1px solid {{ $palette['border'] }}; background-color: {{ $palette['panel_sub'] }}; font-size: 12px; color: {{$palette['muted'] }}; text-align: center;">
                            <a href="{{ $siteUrl }}" style="color: {{ $palette['accent'] }}; text-decoration: none; font-weight: 600;">{{ $appName }}</a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>