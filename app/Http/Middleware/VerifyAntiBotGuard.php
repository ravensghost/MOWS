<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Configuration;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Spatie\Honeypot\ProtectAgainstSpam;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Reusable zero-tracking Anti-Bot Guard middleware delegating the hidden
 * honeypot and minimum form-fill timer layer to spatie/laravel-honeypot
 * whilst retaining MOWS's optional Thematic Q&A Challenge.
 */
class VerifyAntiBotGuard
{
    public const HONEYPOT_FIELD = 'antibot_website';

    public const TIMESTAMP_FIELD = 'antibot_token';

    public const QA_FIELD = 'antibot_qa_answer';

    /**
     * Synchronise live Global Configurations into spatie/laravel-honeypot's
     * runtime config and return the active Anti-Bot UI payload for Blade forms.
     *
     * @return array{honeypot_enabled: bool, qa_enabled: bool, qa_question: string}
     */
    public static function getFormContext(): array
    {
        $settings = self::loadSettings();

        $honeypotEnabled = self::isTruthy($settings['antibot_honeypot_enabled'] ?? '0');
        $minSeconds = max(1, min(30, (int) ($settings['antibot_min_seconds'] ?? 3)));

        self::syncHoneypotConfig($honeypotEnabled, $minSeconds);

        $qaQuestion = trim((string) ($settings['antibot_qa_question'] ?? ''));
        $qaAnswer = trim((string) ($settings['antibot_qa_answer'] ?? ''));
        $qaEnabled = self::isTruthy($settings['antibot_qa_enabled'] ?? '0')
            && $qaQuestion !== ''
            && $qaAnswer !== '';

        return [
            'honeypot_enabled' => $honeypotEnabled,
            'qa_enabled' => $qaEnabled,
            'qa_question' => $qaQuestion,
        ];
    }

    /**
     * Validate incoming requests against active Anti-Bot Guard checks.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $settings = self::loadSettings();

        $honeypotEnabled = self::isTruthy($settings['antibot_honeypot_enabled'] ?? '0');
        $minSeconds = max(1, min(30, (int) ($settings['antibot_min_seconds'] ?? 3)));

        self::syncHoneypotConfig($honeypotEnabled, $minSeconds);

        $runQaAndProceed = function (Request $req) use ($next, $settings): Response {
            // Optional Thematic Q&A Challenge
            $qaQuestion = trim((string) ($settings['antibot_qa_question'] ?? ''));
            $qaAnswerRaw = trim((string) ($settings['antibot_qa_answer'] ?? ''));

            if (self::isTruthy($settings['antibot_qa_enabled'] ?? '0') && $qaQuestion !== '' && $qaAnswerRaw !== '') {
                $submittedAnswer = strtolower(trim((string) $req->input(self::QA_FIELD, '')));
                $acceptedAnswers = array_values(array_filter(array_map(
                    static fn (string $ans): string => strtolower(trim($ans)),
                    explode(',', $qaAnswerRaw)
                )));

                if ($submittedAnswer === '' || ! in_array($submittedAnswer, $acceptedAnswers, true)) {
                    return $this->reject(
                        $req,
                        lexicon(
                            'msg_Security_AntiBotQaFailed',
                            'The verification question answer was incorrect. Please try again.'
                        ),
                        self::QA_FIELD
                    );
                }
            }

            return $next($req);
        };

        // 1. Delegate Honeypot & Minimum Form-Fill Timer to spatie/laravel-honeypot
        if ($honeypotEnabled) {
            return app(ProtectAgainstSpam::class)->handle($request, $runQaAndProceed);
        }

        return $runQaAndProceed($request);
    }

    /**
     * Synchronise runtime Spatie Honeypot configuration from Global Configurations.
     */
    protected static function syncHoneypotConfig(bool $enabled, int $minSeconds): void
    {
        config([
            'honeypot.enabled' => $enabled,
            'honeypot.name_field_name' => self::HONEYPOT_FIELD,
            'honeypot.valid_from_field_name' => self::TIMESTAMP_FIELD,
            'honeypot.amount_of_seconds' => $minSeconds,
        ]);
    }

    /**
     * Load cached global settings safely without throwing if the database is not ready.
     *
     * @return array<string, mixed>
     */
    protected static function loadSettings(): array
    {
        try {
            return Cache::rememberForever('configurations_global', static function (): array {
                return Configuration::whereNot('configuration_token', 'like', 'theme_%')
                    ->pluck('configuration_payload', 'configuration_token')
                    ->toArray();
            });
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Normalise string/boolean configuration payloads into a strict boolean.
     */
    protected static function isTruthy(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'enabled', 'on'], true);
    }

    /**
     * Return a canonical 4-key AJAX JSON error (422) or redirect back with errors.
     */
    protected function reject(Request $request, string $message, string $field = 'antibot'): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'error',
                'message' => $message,
                'data' => [
                    'errors' => [
                        $field => [$message],
                    ],
                ],
                'redirect' => null,
            ], 422);
        }

        return back()
            ->withErrors([$field => $message])
            ->withInput($request->except(['password', 'password_confirmation']));
    }
}
