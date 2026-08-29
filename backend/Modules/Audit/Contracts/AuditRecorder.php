<?php

declare(strict_types=1);

namespace Modules\Audit\Contracts;

use Modules\Audit\Enums\AuditAction;
use Modules\Audit\Enums\AuditOutcome;
use Modules\Audit\ValueObjects\AuditActor;

/**
 * Audit's public write surface.
 *
 * Implementations append an HMAC-chained, immutable entry. The database enforces append-only via
 * `DO INSTEAD NOTHING` rules, so a bug here cannot rewrite history either.
 */
interface AuditRecorder
{
    /**
     * @param  array<string, scalar|array<int|string, scalar>|null>  $context
     *         Field NAMES and non-sensitive values only. A SecretString cannot be passed here:
     *         it refuses serialisation, so the type system blocks the mistake.
     */
    public function record(
        AuditAction $action,
        AuditOutcome $outcome,
        AuditActor $actor,
        ?string $targetType = null,
        ?string $targetId = null,
        array $context = [],
    ): void;
}
