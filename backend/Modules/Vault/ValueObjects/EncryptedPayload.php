<?php

declare(strict_types=1);

namespace Modules\Vault\ValueObjects;

/**
 * The complete on-disk representation of one enveloped secret.
 *
 * Grouping the five persisted columns into one immutable object keeps the encryption service
 * signature honest: it is impossible to decrypt while forgetting the auth tag or the KEK version.
 */
final readonly class EncryptedPayload
{
    public function __construct(
        public string $ciphertext,
        public string $iv,
        public string $authTag,
        public string $wrappedDek,
        public string $kekVersion,
    ) {
    }

    /**
     * @return array{ciphertext: string, iv: string, auth_tag: string, wrapped_dek: string, kek_version: string}
     */
    public function toDatabaseColumns(): array
    {
        return [
            'ciphertext' => $this->ciphertext,
            'iv' => $this->iv,
            'auth_tag' => $this->authTag,
            'wrapped_dek' => $this->wrappedDek,
            'kek_version' => $this->kekVersion,
        ];
    }
}
