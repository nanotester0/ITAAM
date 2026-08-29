<?php

declare(strict_types=1);

namespace Modules\Vault\Exceptions;

use LogicException;

/**
 * Thrown when code reads a secret after it has been zeroized. Always a programming error:
 * it means a reference escaped the request scope it was wiped in.
 */
final class SecretAlreadyWipedException extends LogicException
{
    public function __construct()
    {
        parent::__construct('This secret has already been zeroized and cannot be read again.');
    }
}
