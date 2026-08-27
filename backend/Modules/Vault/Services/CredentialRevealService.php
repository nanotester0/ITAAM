<?php

declare(strict_types=1);

namespace Modules\Vault\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Events\Dispatcher;
use Modules\Asset\Contracts\AssetDirectory;
use Modules\Asset\DataTransferObjects\AssetSummary;
use Modules\System\Contracts\SettingsRepository;
use Modules\System\Enums\SettingKey;
use Modules\Vault\DataTransferObjects\RevealCredentialCommand;
use Modules\Vault\DataTransferObjects\RevealedCredential;
use Modules\Vault\Enums\CredentialAbility;
use Modules\Vault\Events\CredentialRevealDenied;
use Modules\Vault\Events\CredentialViewed;
use Modules\Vault\Exceptions\CredentialNotFoundException;
use Modules\Vault\Exceptions\UnauthorizedCredentialAccessException;
use Modules\Vault\Models\Credential;
use Modules\Vault\Repositories\CredentialRepository;
use Modules\Vault\ValueObjects\SecretString;
use Throwable;

/**
 * Orchestrates the credential reveal use case: authorize → decrypt → audit → return.
 *
 * This class owns the ordering guarantees. Nothing else in the codebase may decrypt a credential,
 * and the audit entry is written before the plaintext is handed back — so an unlogged reveal is
 * structurally impossible rather than merely unlikely.
 */
final readonly class CredentialRevealService
{
    private const AUDIT_TARGET_TYPE = 'credential';

    public function __construct(
        private CredentialRepository $credentials,
        private AssetDirectory $assets,
        private EnvelopeEncryptionService $encryption,
        private SettingsRepository $settings,
        private Gate $gate,
        private Dispatcher $events,
    ) {
    }

    /**
     * @throws CredentialNotFoundException when the asset or credential does not exist
     * @throws UnauthorizedCredentialAccessException when the actor may not reveal it
     * @throws \Modules\Vault\Exceptions\DecryptionFailedException on integrity failure
     */
    public function reveal(RevealCredentialCommand $command): RevealedCredential
    {
        $asset = $this->assets->findSummary($command->assetId)
            ?? throw CredentialNotFoundException::forAsset($command->assetId);

        $credential = $this->credentials->findRevealable($command->assetId, $command->credentialId)
            ?? throw CredentialNotFoundException::forAsset($command->assetId);

        $this->guardRevealIsAuthorized($credential, $command);

        $secret = $this->encryption->decrypt(
            $credential->payload(),
            $credential->additionalAuthenticatedData(),
        );

        $this->auditRevealOrWipe($secret, $credential, $asset, $command);

        return new RevealedCredential(
            credentialId: $credential->id,
            assetId: $asset->id,
            assetName: $asset->name,
            label: $credential->label,
            type: $credential->credential_type,
            usernameHint: $credential->username_hint,
            secret: $secret,
            revealedAt: CarbonImmutable::now(),
            autoHideSeconds: $this->settings->integer(SettingKey::CredentialAutoHideSeconds),
        );
    }

    /**
     * Denied attempts are audited too — a Password User probing assets they are not assigned to is
     * exactly the signal an auditor needs.
     */
    private function guardRevealIsAuthorized(Credential $credential, RevealCredentialCommand $command): void
    {
        $isAuthorized = $this->gate->allows(CredentialAbility::Reveal->value, $credential);

        if ($isAuthorized) {
            return;
        }

        $this->events->dispatch(new CredentialRevealDenied(
            credentialId: $credential->id,
            assetId: $command->assetId,
            actorId: $command->actorId,
            actorUsername: $command->actorUsername,
            ipAddress: $command->ipAddress,
            userAgent: $command->userAgent,
        ));

        throw UnauthorizedCredentialAccessException::forAsset($command->assetId, $command->actorId);
    }

    /**
     * The audit listener for this event is synchronous and transactional. If it fails, the reveal
     * fails and the plaintext is destroyed before the exception propagates: no log, no secret.
     */
    private function auditRevealOrWipe(
        SecretString $secret,
        Credential $credential,
        AssetSummary $asset,
        RevealCredentialCommand $command,
    ): void {
        try {
            $this->events->dispatch(new CredentialViewed(
                credentialId: $credential->id,
                assetId: $asset->id,
                assetName: $asset->name,
                actorId: $command->actorId,
                actorUsername: $command->actorUsername,
                ipAddress: $command->ipAddress,
                userAgent: $command->userAgent,
            ));
        } catch (Throwable $auditFailure) {
            $secret->wipe();

            throw $auditFailure;
        }
    }
}
