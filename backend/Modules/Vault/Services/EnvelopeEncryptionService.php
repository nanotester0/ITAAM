<?php

declare(strict_types=1);

namespace Modules\Vault\Services;

use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Exceptions\DecryptionFailedException;
use Modules\Vault\ValueObjects\EncryptedPayload;
use Modules\Vault\ValueObjects\SecretString;

/**
 * The only place in the application where credential plaintext is produced or consumed.
 *
 * Scheme: AES-256-GCM envelope encryption.
 *   - a unique Data Encryption Key per credential write (so a GCM nonce is never reused
 *     across two plaintexts, which would be catastrophic for the cipher);
 *   - the DEK wrapped by a Key Encryption Key held in an external KMS;
 *   - the credential identity bound as Additional Authenticated Data, so ciphertext copied
 *     between rows by an attacker with database write access fails authentication.
 */
final readonly class EnvelopeEncryptionService
{
    private const CIPHER = 'aes-256-gcm';

    /** GCM's standard nonce length. Longer nonces are re-hashed internally and gain nothing. */
    private const IV_LENGTH_BYTES = 12;

    private const AUTH_TAG_LENGTH_BYTES = 16;

    private const DATA_KEY_LENGTH_BYTES = 32;

    public function __construct(private KeyManagementService $kms)
    {
    }

    /**
     * @param  string  $additionalAuthenticatedData  binds the ciphertext to one credential row
     */
    public function encrypt(SecretString $plaintext, string $additionalAuthenticatedData): EncryptedPayload
    {
        $dataKey = random_bytes(self::DATA_KEY_LENGTH_BYTES);
        $iv = random_bytes(self::IV_LENGTH_BYTES);
        $authTag = '';

        try {
            $ciphertext = openssl_encrypt(
                $plaintext->expose(),
                self::CIPHER,
                $dataKey,
                OPENSSL_RAW_DATA,
                $iv,
                $authTag,
                $additionalAuthenticatedData,
                self::AUTH_TAG_LENGTH_BYTES,
            );

            $wrappedDataKey = $this->kms->wrapDataKey($dataKey);
        } finally {
            sodium_memzero($dataKey);
        }

        if ($ciphertext === false) {
            throw DecryptionFailedException::duringEncryption();
        }

        return new EncryptedPayload(
            ciphertext: $ciphertext,
            iv: $iv,
            authTag: $authTag,
            wrappedDek: $wrappedDataKey,
            kekVersion: $this->kms->activeKekVersion(),
        );
    }

    /**
     * @param  string  $additionalAuthenticatedData  must match the value used at encryption time
     *
     * @throws DecryptionFailedException when the authentication tag does not verify
     */
    public function decrypt(EncryptedPayload $payload, string $additionalAuthenticatedData): SecretString
    {
        $dataKey = $this->kms->unwrapDataKey($payload->wrappedDek, $payload->kekVersion);

        try {
            $plaintext = openssl_decrypt(
                $payload->ciphertext,
                self::CIPHER,
                $dataKey,
                OPENSSL_RAW_DATA,
                $payload->iv,
                $payload->authTag,
                $additionalAuthenticatedData,
            );
        } finally {
            sodium_memzero($dataKey);
        }

        // A false return means the tag failed: the ciphertext, IV, AAD or key was tampered with.
        // We surface no detail to the caller — distinguishing failure modes is an oracle.
        if ($plaintext === false) {
            throw DecryptionFailedException::authenticationTagMismatch();
        }

        return new SecretString($plaintext);
    }

    /**
     * Re-wraps an existing DEK under the active KEK without touching the ciphertext.
     *
     * This is what makes KEK rotation an O(n) metadata operation rather than a full re-encryption:
     * no credential is ever decrypted, so no plaintext exists during a rotation.
     */
    public function rewrapDataKey(EncryptedPayload $payload): EncryptedPayload
    {
        $dataKey = $this->kms->unwrapDataKey($payload->wrappedDek, $payload->kekVersion);

        try {
            $rewrapped = $this->kms->wrapDataKey($dataKey);
        } finally {
            sodium_memzero($dataKey);
        }

        return new EncryptedPayload(
            ciphertext: $payload->ciphertext,
            iv: $payload->iv,
            authTag: $payload->authTag,
            wrappedDek: $rewrapped,
            kekVersion: $this->kms->activeKekVersion(),
        );
    }
}
