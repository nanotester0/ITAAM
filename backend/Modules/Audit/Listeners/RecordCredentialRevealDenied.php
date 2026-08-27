<?php

declare(strict_types=1);

namespace Modules\Audit\Listeners;

use Modules\Audit\Contracts\AuditRecorder;
use Modules\Audit\Enums\AuditAction;
use Modules\Audit\Enums\AuditOutcome;
use Modules\Audit\ValueObjects\AuditActor;
use Modules\Vault\Events\CredentialRevealDenied;

/**
 * Records a rejected reveal attempt.
 *
 * Failed authorization is a stronger security signal than success: repeated denials from one
 * actor are how an auditor spots someone probing assets they are not assigned to.
 */
final readonly class RecordCredentialRevealDenied
{
    public function __construct(private AuditRecorder $recorder)
    {
    }

    public function handle(CredentialRevealDenied $event): void
    {
        $this->recorder->record(
            action: AuditAction::CredentialViewed,
            outcome: AuditOutcome::Failure,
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
                'denial_reason' => 'not_authorized',
            ],
        );
    }
}
