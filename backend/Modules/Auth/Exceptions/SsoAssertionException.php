<?php

declare(strict_types=1);

namespace Modules\Auth\Exceptions;

use Symfony\Component\HttpFoundation\Response;

/**
 * An SSO assertion failed validation: bad signature, wrong audience, expired window, or a replayed
 * assertion identifier.
 *
 * The public message is deliberately uninformative. Telling an attacker which check failed turns
 * the endpoint into an oracle for crafting a valid assertion.
 */
final class SsoAssertionException extends AuthException
{
    public static function rejected(string $reason): self
    {
        return new self(sprintf('SSO assertion rejected: %s', $reason));
    }

    public function httpStatus(): int
    {
        return Response::HTTP_FORBIDDEN;
    }

    public function errorCode(): string
    {
        return 'auth.sso_assertion_rejected';
    }

    public function publicMessage(): string
    {
        return 'Single sign-on could not be completed.';
    }
}
