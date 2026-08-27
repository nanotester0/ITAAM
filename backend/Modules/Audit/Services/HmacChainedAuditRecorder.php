<?php

declare(strict_types=1);

namespace Modules\Audit\Services;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Modules\Audit\Contracts\AuditRecorder;
use Modules\Audit\Enums\AuditAction;
use Modules\Audit\Enums\AuditOutcome;
use Modules\Audit\ValueObjects\AuditActor;

/**
 * Append-only audit writer with an HMAC hash chain.
 *
 * Each entry's HMAC covers a canonical serialisation of the entry plus the previous entry's HMAC.
 * Editing or deleting any row therefore breaks every subsequent link, making tampering detectable
 * by `php artisan audit:verify` even when the attacker holds database write access.
 *
 * The chaining key lives in the KMS and is not readable by the role the application uses for
 * ordinary requests, so a compromised worker cannot recompute a valid chain.
 */
final readonly class HmacChainedAuditRecorder implements AuditRecorder
{
    private const TABLE = 'audit_logs';

    private const HASH_ALGORITHM = 'sha256';

    public function __construct(
        private ConnectionInterface $connection,
        private Config $config,
    ) {
    }

    /**
     * @param  array<string, scalar|array<int|string, scalar>|null>  $context
     */
    public function record(
        AuditAction $action,
        AuditOutcome $outcome,
        AuditActor $actor,
        ?string $targetType = null,
        ?string $targetId = null,
        array $context = [],
    ): void {
        $entry = [
            'occurred_at' => now()->toIso8601ZuluString(),
            'action' => $action->value,
            'outcome' => $outcome->value,
            'actor_id' => $actor->userId,
            'actor_username' => $actor->username,
            'actor_ip' => $actor->ipAddress,
            'actor_user_agent' => $actor->userAgent,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'context' => json_encode($context, JSON_THROW_ON_ERROR),
        ];

        // Serialisable isolation keeps the chain totally ordered under concurrent writes; without
        // it two requests could read the same previous_hmac and fork the chain.
        $this->connection->transaction(function () use ($entry): void {
            $previousHmac = $this->latestHmac();

            $this->connection->table(self::TABLE)->insert($entry + [
                'previous_hmac' => $previousHmac,
                'entry_hmac' => $this->chainHmac($entry, $previousHmac),
                'hmac_key_version' => $this->keyVersion(),
            ]);
        });
    }

    private function latestHmac(): ?string
    {
        /** @var string|null $hmac */
        $hmac = $this->connection->table(self::TABLE)
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('entry_hmac');

        return $hmac;
    }

    /**
     * @param  array<string, string|null>  $entry
     */
    private function chainHmac(array $entry, ?string $previousHmac): string
    {
        $canonical = json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return hash_hmac(
            self::HASH_ALGORITHM,
            $canonical.($previousHmac ?? ''),
            $this->chainKey(),
            binary: true,
        );
    }

    private function chainKey(): string
    {
        return (string) $this->config->get('audit.hmac_key');
    }

    private function keyVersion(): string
    {
        return (string) $this->config->get('audit.hmac_key_version');
    }
}
