<?php

declare(strict_types=1);

namespace Modules\Auth\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base class for every failure originating inside the Auth module, so the central handler can
 * format all of them into the standard envelope without knowing the individual cases.
 */
abstract class AuthException extends RuntimeException
{
    abstract public function errorCode(): string;

    abstract public function publicMessage(): string;

    public function httpStatus(): int
    {
        return Response::HTTP_UNAUTHORIZED;
    }
}
