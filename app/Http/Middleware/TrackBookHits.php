<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records per-request SQL query and asset hit telemetry strictly when
 * `app.debug` is enabled, flashing `debug_hits` and injecting live metrics
 * into the footer placeholder.
 */
class TrackBookHits
{
    public const PLACEHOLDER = '<!-- MOWS_DEBUG_TELEMETRY -->';

    /**
     * Handle an incoming request and record/inject live debug telemetry when debugging.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $isDebug = (bool) config('app.debug');

        if ($isDebug) {
            DB::enableQueryLog();
        }

        $response = $next($request);

        if ($isDebug && ! $request->expectsJson() && method_exists($response, 'getContent')) {
            $content = (string) $response->getContent();

            preg_match_all('/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i', $content, $cssMatches);
            preg_match_all('/<script\b[^>]*>/i', $content, $jsMatches);
            preg_match_all('/<img\b[^>]*>/i', $content, $imgMatches);

            $cssCount = count($cssMatches[0]);
            $jsCount = count($jsMatches[0]);
            $imgCount = count($imgMatches[0]);
            $queryCount = count(DB::getQueryLog());

            // Total estimated hits: 1 (the book view itself) + stylesheets + scripts + <img> tags
            $estimatedHits = 1 + $cssCount + $jsCount + $imgCount;

            session()->flash('debug_hits', [
                'queries' => $queryCount,
                'css' => $cssCount,
                'js' => $jsCount,
                'images' => $imgCount,
                'total_hits' => $estimatedHits,
            ]);

            if (method_exists($response, 'setContent') && str_contains($content, self::PLACEHOLDER)) {
                $loadTime = number_format(microtime(true) - LARAVEL_START, 2);

                $tooltip = e(lexicon('tooltip_common_HitMonitor', 'Shared-Hosting Asset & Query Monitor'));
                $estHitsLabel = e(lexicon('label_common_EstHits', 'Est. Hits:'));
                $loadLabel = e(lexicon('label_common_LoadTime', 'Load:'));

                $badgeHtml = '<span class="text-sm text-warning font-mono cursor-pointer flex flex-row items-center gap-xs"'
                    . ' x-tooltip="\'' . addslashes($tooltip) . '\'"'
                    . ' title="' . $tooltip . '"'
                    . ' aria-label="' . $tooltip . '">'
                    . '<i class="bi bi-lightning-charge" aria-hidden="true"></i>'
                    . '<span>' . $estHitsLabel . ' <span class="font-bold">' . $estimatedHits . '</span>'
                    . ' (Q: ' . $queryCount . ' | CSS: ' . $cssCount . ' | JS: ' . $jsCount . ' | Img: ' . $imgCount . ') | '
                    . $loadLabel . ' ' . $loadTime . 's</span>'
                    . '</span>';

                $response->setContent(str_replace(self::PLACEHOLDER, $badgeHtml, $content));
            }
        }

        return $response;
    }
}