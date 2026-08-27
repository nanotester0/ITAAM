<?php

declare(strict_types=1);

namespace Modules\Vault\DataTransferObjects;

use Carbon\CarbonImmutable;
use Modules\Vault\Enums\CredentialType;
use Modules\Vault\ValueObjects\SecretString;

/**
 * The result of a successful reveal. Lives for the duration of one request and is wiped by the
 * controller's `finally` block once the response body has been rendered.
 */
final readonly class RevealedCredential
{
    public function __construct(
        public string $credentialId,
        public string $assetId,
        public string $assetName,
        public string $label,
        public CredentialType $type,
        public ?string $usernameHint,
        public SecretString $secret,
        public CarbonImmutable $revealedAt,
        public int $autoHideSeconds,
    ) {
    }
}
