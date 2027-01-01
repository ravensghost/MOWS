<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;
use Throwable;

/**
 * Abstract base renderable exception returning the canonical 4-key JSON envelope
 * on /api/* and JSON requests, and clean error views/redirects on web requests.
 */
abstract class DomainHttpException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        string $message,
        protected readonly int $statusCode = 400,
        protected readonly array $data = [],
        protected readonly ?string $redirect = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * HTTP status code for this domain exception.
     */
    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Additional structured payload included in the JSON envelope's data key.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->data;
    }

    /**
     * Render the exception into an HTTP response.
     */
    public function render(Request $request): JsonResponse|RedirectResponse|Response
    {
        if ($request->expectsJson() || $request->is('api/*') || $request->ajax()) {
            return new JsonResponse([
                'success' => false,
                'message' => $this->getMessage(),
                'data' => $this->data,
                'redirect' => $this->redirect,
            ], $this->statusCode);
        }

        if ($this->redirect !== null) {
            return redirect($this->redirect)->with('error', $this->getMessage());
        }

        $view = "errors.{$this->statusCode}";
        if (view()->exists($view)) {
            return response()->view($view, [
                'message' => $this->getMessage(),
                'data' => $this->data,
            ], $this->statusCode);
        }

        return response($this->getMessage(), $this->statusCode);
    }
}
