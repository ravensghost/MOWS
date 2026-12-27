<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates HMAC-SHA256 request signatures (`X-Signature`) and replay-window
 * timestamps (`X-Timestamp`) at the request boundary strictly for `pulse.json`
 * acknowledgements and Ecosystem Bridges / Satellite Directory relays.
 */
class VerifySignedPayload
{
    public const SIGNATURE_HEADER = 'X-Signature';

    public const TIMESTAMP_HEADER = 'X-Timestamp';

    public const REPLAY_WINDOW_SECONDS = 300; // 5 minutes

    /**
     * Verify the incoming request's HMAC-SHA256 signature and timestamp freshness.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $secretConfigKey = null): Response
    {
        $providedSignature = trim((string) $request->header(self::SIGNATURE_HEADER, ''));
        $rawTimestamp = trim((string) $request->header(self::TIMESTAMP_HEADER, ''));

        if ($providedSignature === '' || $rawTimestamp === '' || ! ctype_digit($rawTimestamp)) {
            return $this->unauthorised('Missing or malformed signed payload headers.');
        }

        $timestamp = (int) $rawTimestamp;
        if (abs(now()->timestamp - $timestamp) > self::REPLAY_WINDOW_SECONDS) {
            return $this->unauthorised('Signed payload timestamp is outside the permitted replay window.');
        }

        $signingSecret = $this->resolveSigningSecret($secretConfigKey);
        if ($signingSecret === '') {
            return $this->unauthorised('Signing secret is not configured.');
        }

        $expectedSignature = self::computeSignature($timestamp, (string) $request->getContent(), $signingSecret);

        if (! hash_equals($expectedSignature, strtolower($providedSignature))) {
            return $this->unauthorised('Invalid payload signature.');
        }

        return $next($request);
    }

    /**
     * Compute the canonical lowercase hex HMAC-SHA256 signature for `"{$timestamp}.{$rawBody}"`.
     */
    public static function computeSignature(int $timestamp, string $rawBody, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
    }

    /**
     * Resolve the raw HMAC signing secret from configuration (decoding `base64:` APP_KEYs).
     */
    protected function resolveSigningSecret(?string $secretConfigKey = null): string
    {
        $key = (string) config($secretConfigKey ?: 'app.key', '');

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            return is_string($decoded) ? $decoded : '';
        }

        return $key;
    }

    /**
     * Return a canonical 4-key AJAX JSON 401 response.
     */
    protected function unauthorised(string $message): JsonResponse
    {
        return response()->json([
            'status' => 'error',
            'message' => $message,
            'data' => null,
            'redirect' => null,
        ], 401);
    }
}
