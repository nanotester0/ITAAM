<?php

declare(strict_types=1);

namespace Modules\Vault\Enums;

/**
 * Credential shapes the vault stores. Backed by the string persisted in `credentials.credential_type`.
 */
enum CredentialType: string
{
    case Password = 'password';
    case ApiKey = 'api_key';
    case SshPrivateKey = 'ssh_private_key';
    case Certificate = 'certificate';

    /**
     * Whether the SPA should offer a masked single-line reveal (as opposed to a multi-line block).
     */
    public function isSingleLine(): bool
    {
        return match ($this) {
            self::Password, self::ApiKey => true,
            self::SshPrivateKey, self::Certificate => false,
        };
    }

    public function translationKey(): string
    {
        return 'vault:credentialType.'.$this->value;
    }
}
