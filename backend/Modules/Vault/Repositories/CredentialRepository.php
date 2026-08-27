<?php

declare(strict_types=1);

namespace Modules\Vault\Repositories;

use Modules\Vault\Models\Credential;

/**
 * Internal to Vault. Exists so the service never writes query builder chains inline, which keeps
 * the "select only what we need" rule (no `SELECT *` pulling ciphertext into unrelated queries)
 * in one auditable place.
 */
final readonly class CredentialRepository
{
    /**
     * @var list<string> Columns required to decrypt and describe a credential.
     */
    private const REVEAL_COLUMNS = [
        'id', 'asset_id', 'label', 'credential_type', 'username_hint',
        'ciphertext', 'iv', 'auth_tag', 'wrapped_dek', 'kek_version', 'version',
    ];

    public function findRevealable(string $assetId, string $credentialId): ?Credential
    {
        return Credential::query()
            ->select(self::REVEAL_COLUMNS)
            ->where('id', $credentialId)
            ->where('asset_id', $assetId)
            ->first();
    }
}
