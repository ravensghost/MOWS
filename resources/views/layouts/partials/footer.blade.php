<footer class="site-footer" role="contentinfo">
    <div class="site-footer__inner">
        <div class="site-footer__group site-footer__group--identity">
            <span class="site-footer__item">
                &copy; {{ date('Y') }} {{ config('app.name', 'MOWS') }}
            </span>
            <span class="site-footer__sep" aria-hidden="true">&middot;</span>
            <span class="site-footer__item">
                Engine v{{ config('app.version', '1.0.0') }}
            </span>
            <span class="site-footer__sep" aria-hidden="true">&middot;</span>
            <span class="site-footer__item">
                Skin: {{ $activeSkin ?? session('skin', config('mows.default_skin', 'default')) }}
            </span>
            <span class="site-footer__sep" aria-hidden="true">&middot;</span>
            <span class="site-footer__item">
                @auth
                    User: {{ auth()->user()->name }}
                @else
                    Status: Guest
                @endauth
            </span>
        </div>

        <nav class="site-footer__group site-footer__group--nav" aria-label="Footer navigation">
            <a class="site-footer__link" href="{{ url('/terms') }}">Terms of Service</a>
            <span class="site-footer__sep" aria-hidden="true">&middot;</span>
            <a class="site-footer__link" href="{{ url('/privacy') }}">Privacy Policy</a>
            <span class="site-footer__sep" aria-hidden="true">&middot;</span>
            <a class="site-footer__link" href="{{ url('/credits') }}">Credits</a>
        </nav>

        <div class="site-footer__group site-footer__group--telemetry">
            <span class="site-footer__item">
                Server Time: {{ now()->format('Y-m-d H:i:s T') }}
            </span>
            <span class="site-footer__sep" aria-hidden="true">&middot;</span>
            <span class="site-footer__item">
                Lang: {{ strtoupper(app()->getLocale()) }}
            </span>

            @if(config('app.debug'))
                @php
                    $queryCount = \Illuminate\Support\Facades\DB::getQueryLog()
                        ? count(\Illuminate\Support\Facades\DB::getQueryLog())
                        : 0;
                    $loadTimeMs = defined('LARAVEL_START')
                        ? round((microtime(true) - LARAVEL_START) * 1000, 2)
                        : 0;
                @endphp
                <span class="site-footer__sep" aria-hidden="true">&middot;</span>
                <span class="site-footer__item site-footer__debug" title="Debug mode enabled">
                    Queries: {{ $queryCount }} | Load: {{ $loadTimeMs }} ms
                </span>
            @endif
        </div>
    </div>
</footer>