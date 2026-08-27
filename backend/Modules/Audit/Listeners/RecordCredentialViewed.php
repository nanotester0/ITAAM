<?php

declare(strict_types=1);

namespace Modules\Audit\Listeners;

use Modules\Audit\Contracts\AuditRecorder;
use Modules\Audit\Enums\AuditAction;
use Modules\Audit\Enums\AuditOutcome;
use Modules\Audit\ValueObjects\AuditActor;
use Modules\Vault\Events\CredentialViewed;

/**
 * Records a successful credential reveal.
 *
 * Deliberately NOT implementing ShouldQueue. Every other audit listener queues; this one runs
 * inline inside the request so that a Redis outage cannot silently drop the single most
 * compliance-critical event in the system.
 *
 * @see AuditAction::requiresSynchronousWrite()
 */
final readonly class RecordCredentialViewed
{
    public function __construct(private AuditRecorder $recorder)
    {
    }

    public function handle(CredentialViewed $event): void
    {
        $this->recorder->record(
            action: AuditAction::CredentialViewed,
            outcome: AuditOutcome::Success,
            actor: new AuditActor(
                userId: $event->actorId,
                username: $event->actorUsername,
                ipAddress: $event->ipAddress,
                userAgent: $event->userAgent,
            ),
            targetType: 'credential',
            targetId: $event->credentialId,
            context: [
                'asset_id' => $event->assetId,
                'asset_name' => $event->assetName,
            ],
        );
    }
}
