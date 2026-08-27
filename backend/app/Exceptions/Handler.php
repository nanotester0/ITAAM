<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\ApiEnvelope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as BaseHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Vault\Exceptions\DecryptionFailedException;
use Modules\Vault\Exceptions\VaultException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Centralised error formatting.
 *
 * Two guarantees this class exists to provide:
 *   1. every error leaves the application in the documented envelope shape;
 *   2. no internal detail — SQL, file paths, key identifiers, stack traces — reaches a client,
 *      regardless of what threw.
 */
final class Handler extends BaseHandler
{
    /**
     * Fields scrubbed from the flashed request payload after a validation failure.
     *
     * @var list<string>
     */
    protected $dontFlash = ['password', 'password_confirmation', 'secret', 'totp_code'];

    public function render($request, Throwable $e): Response
    {
        return $request->expectsJson()
            ? $this->renderJson($request, $e)
            : parent::render($request, $e);
    }

    private function renderJson(Request $request, Throwable $e): JsonResponse
    {
        $meta = ['request_id' => (string) $request->attributes->get('request_id')];

        return match (true) {
            $e instanceof ValidationException => new JsonResponse(
                ApiEnvelope::validationFailure($e->errors(), $meta),
                Response::HTTP_UNPROCESSABLE_ENTITY,
            ),
            $e instanceof VaultException => $this->renderVaultException($e, $meta),
            $e instanceof AuthenticationException => $this->envelope(
                'auth.unauthenticated', 'Unauthenticated', Response::HTTP_UNAUTHORIZED, $meta,
            ),
            $e instanceof AuthorizationException => $this->envelope(
                'auth.forbidden', 'Forbidden', Response::HTTP_FORBIDDEN, $meta,
            ),
            $e instanceof ModelNotFoundException => $this->envelope(
                'resource.not_found', 'Not found', Response::HTTP_NOT_FOUND, $meta,
            ),
            $e instanceof HttpExceptionInterface => $this->envelope(
                'http.error', 'Request failed', $e->getStatusCode(), $meta,
            ),
            default => $this->renderUnexpected($e, $meta),
        };
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function renderVaultException(VaultException $e, array $meta): JsonResponse
    {
        // Tag verification failures are treated as potential integrity attacks, never as noise.
        if ($e instanceof DecryptionFailedException) {
            Log::critical('Credential integrity failure', ['exception' => $e->getMessage()] + $meta);
        }

        return new JsonResponse(
            ApiEnvelope::error($e->errorCode(), $e->publicMessage(), meta: $meta),
            $e->httpStatus(),
        );
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function renderUnexpected(Throwable $e, array $meta): JsonResponse
    {
        Log::error($e->getMessage(), ['exception' => $e] + $meta);

        return $this->envelope(
            'server.error',
            'An unexpected error occurred.',
            Response::HTTP_INTERNAL_SERVER_ERROR,
            $meta,
        );
    }

    /**
     * @param  array<string, string>  $meta
     */
    private function envelope(string $code, string $title, int $status, array $meta): JsonResponse
    {
        return new JsonResponse(ApiEnvelope::error($code, $title, meta: $meta), $status);
    }
}
