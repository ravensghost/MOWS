<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Configuration;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Reusable zero-tracking Anti-Bot Guard middleware enforcing an optional
 * hidden honeypot + minimum form-fill timer and/or a Thematic Q&A Challenge
 * configured in Global Configurations.
 */
class VerifyAntiBotGuard
{
    public const HONEYPOT_FIELD = 'antibot_website';

    public const TIMESTAMP_FIELD = 'antibot_token';

    public const QA_FIELD = 'antibot_qa_answer';

    /**
     * Generate a signed timestamp token for hidden form rendering inside <x-meta>.
     */
    public static function issueTimestampToken(): string
    {
        $timestamp = (string) now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp, (string) config('app.key', 'antibot-fallback-key'));

        return $timestamp . '|' . $signature;
    }

    /**
     * Inspect cached global settings and return the active Anti-Bot UI payload
     * for Blade form components.
     *
     * @return array{honeypot_enabled: bool, qa_enabled: bool, qa_question: string, token: string}
     */
    public static function getFormContext(): array
    {
        $settings = self::loadSettings();

        $honeypotEnabled = self::isTruthy($settings['antibot_honeypot_enabled'] ?? '0');
        $qaQuestion = trim((string) ($settings['antibot_qa_question'] ?? ''));
        $qaAnswer = trim((string) ($settings['antibot_qa_answer'] ?? ''));
        $qaEnabled = self::isTruthy($settings['antibot_qa_enabled'] ?? '0')
            && $qaQuestion !== ''
            && $qaAnswer !== '';

        return [
            'honeypot_enabled' => $honeypotEnabled,
            'qa_enabled' => $qaEnabled,
            'qa_question' => $qaQuestion,
            'token' => $honeypotEnabled ? self::issueTimestampToken() : '',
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

        // 1. Hidden Honeypot & Minimum Form-Fill Timer
        if (self::isTruthy($settings['antibot_honeypot_enabled'] ?? '0')) {
            $honeypotValue = trim((string) $request->input(self::HONEYPOT_FIELD, ''));
            if ($honeypotValue !== '') {
                return $this->reject(
                    $request,
                    lexicon('msg_Security_AntiBotFailed', 'Your submission could not be verified. Please try again.')
                );
            }

            $minSeconds = max(1, min(30, (int) ($settings['antibot_min_seconds'] ?? 3)));
            $renderedAt = $this->verifyTimestampToken((string) $request->input(self::TIMESTAMP_FIELD, ''));

            if ($renderedAt === null || (now()->timestamp - $renderedAt) < $minSeconds) {
                return $this->reject(
                    $request,
                    lexicon(
                        'msg_Security_AntiBotTooFast',
                        'Form submitted too quickly. Please wait a moment and try again.'
                    )
                );
            }
        }

        // 2. Optional Thematic Q&A Challenge
        $qaQuestion = trim((string) ($settings['antibot_qa_question'] ?? ''));
        $qaAnswerRaw = trim((string) ($settings['antibot_qa_answer'] ?? ''));

        if (self::isTruthy($settings['antibot_qa_enabled'] ?? '0') && $qaQuestion !== '' && $qaAnswerRaw !== '') {
            $submittedAnswer = strtolower(trim((string) $request->input(self::QA_FIELD, '')));
            $acceptedAnswers = array_values(array_filter(array_map(
                static fn (string $ans): string => strtolower(trim($ans)),
                explode(',', $qaAnswerRaw)
            )));

            if ($submittedAnswer === '' || ! in_array($submittedAnswer, $acceptedAnswers, true)) {
                return $this->reject(
                    $request,
                    lexicon(
                        'msg_Security_AntiBotQaFailed',
                        'The verification question answer was incorrect. Please try again.'
                    ),
                    self::QA_FIELD
                );
            }
        }

        return $next($request);
    }

    /**
     * Verify the HMAC signature on a rendered timestamp token and return its Unix timestamp.
     */
    protected function verifyTimestampToken(string $rawToken): ?int
    {
        if ($rawToken === '' || ! str_contains($rawToken, '|')) {
            return null;
        }

        [$timestamp, $providedSignature] = explode('|', $rawToken, 2);

        if (! ctype_digit($timestamp) || $providedSignature === '') {
            return null;
        }

        $expectedSignature = hash_hmac('sha256', $timestamp, (string) config('app.key', 'antibot-fallback-key'));

        if (! hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $numericTimestamp = (int) $timestamp;

        // Reject tokens from the future or older than 24 hours
        if ($numericTimestamp > now()->timestamp || (now()->timestamp - $numericTimestamp) > 86400) {
            return null;
        }

        return $numericTimestamp;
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
                'data' => null,
                'redirect' => null,
                'errors' => [$field => [$message]],
            ], 422);
        }

        return back()
            ->withErrors([$field => $message])
            ->withInput($request->except(['password', 'password_confirmation']));
    }
}