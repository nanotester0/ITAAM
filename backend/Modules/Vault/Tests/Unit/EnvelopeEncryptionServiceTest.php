<?php

declare(strict_types=1);

namespace Modules\Vault\Tests\Unit;

use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Exceptions\DecryptionFailedException;
use Modules\Vault\Exceptions\SecretSerializationException;
use Modules\Vault\Services\EnvelopeEncryptionService;
use Modules\Vault\Tests\Doubles\InMemoryKeyManagementService;
use Modules\Vault\ValueObjects\EncryptedPayload;
use Modules\Vault\ValueObjects\SecretString;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Unit coverage for the one class allowed to touch plaintext.
 */
final class EnvelopeEncryptionServiceTest extends TestCase
{
    private const PLAINTEXT = 'Sup3r$ecret-Router-Pass';

    private const AAD = 'credential:0192f0c1-0000-7000-8000-000000000001:v1';

    private EnvelopeEncryptionService $service;

    private KeyManagementService $kms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kms = new InMemoryKeyManagementService();
        $this->service = new EnvelopeEncryptionService($this->kms);
    }

    #[Test]
    public function it_round_trips_a_secret(): void
    {
        $payload = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);

        $this->assertSame(self::PLAINTEXT, $this->service->decrypt($payload, self::AAD)->expose());
    }

    #[Test]
    public function ciphertext_never_contains_the_plaintext(): void
    {
        $payload = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);

        $this->assertStringNotContainsString(self::PLAINTEXT, $payload->ciphertext);
    }

    #[Test]
    public function every_encryption_uses_a_fresh_nonce_and_data_key(): void
    {
        $first = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);
        $second = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);

        // Identical plaintext must never produce identical ciphertext: that would leak equality
        // between credentials and, with a reused GCM nonce, break the cipher outright.
        $this->assertNotSame($first->iv, $second->iv);
        $this->assertNotSame($first->wrappedDek, $second->wrappedDek);
        $this->assertNotSame($first->ciphertext, $second->ciphertext);
    }

    #[Test]
    public function it_rejects_ciphertext_moved_between_credential_rows(): void
    {
        $payload = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);

        $this->expectException(DecryptionFailedException::class);

        // Simulates an attacker with database write access swapping a high-value credential's
        // ciphertext into a row they are assigned to. The AAD binding defeats it.
        $this->service->decrypt($payload, 'credential:0192f0c1-0000-7000-8000-000000000999:v1');
    }

    #[Test]
    public function it_rejects_tampered_ciphertext(): void
    {
        $payload = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);
        $tampered = new EncryptedPayload(
            ciphertext: $payload->ciphertext ^ str_repeat("\x01", strlen($payload->ciphertext)),
            iv: $payload->iv,
            authTag: $payload->authTag,
            wrappedDek: $payload->wrappedDek,
            kekVersion: $payload->kekVersion,
        );

        $this->expectException(DecryptionFailedException::class);

        $this->service->decrypt($tampered, self::AAD);
    }

    #[Test]
    public function rewrapping_changes_the_key_wrapper_but_not_the_ciphertext(): void
    {
        $original = $this->service->encrypt(new SecretString(self::PLAINTEXT), self::AAD);
        $this->kms->rotateKek('v2');

        $rewrapped = $this->service->rewrapDataKey($original);

        $this->assertSame($original->ciphertext, $rewrapped->ciphertext, 'KEK rotation must not re-encrypt.');
        $this->assertSame('v2', $rewrapped->kekVersion);
        $this->assertSame(self::PLAINTEXT, $this->service->decrypt($rewrapped, self::AAD)->expose());
    }

    #[Test]
    public function a_wiped_secret_cannot_be_read_again(): void
    {
        $secret = new SecretString(self::PLAINTEXT);
        $secret->wipe();

        $this->assertTrue($secret->isWiped());
        $this->expectException(\Modules\Vault\Exceptions\SecretAlreadyWipedException::class);
        $secret->expose();
    }

    #[Test]
    public function a_secret_refuses_serialisation(): void
    {
        $this->expectException(SecretSerializationException::class);

        serialize(new SecretString(self::PLAINTEXT));
    }

    #[Test]
    public function debug_output_is_redacted(): void
    {
        $dump = print_r(new SecretString(self::PLAINTEXT), return: true);

        $this->assertStringNotContainsString(self::PLAINTEXT, $dump);
        $this->assertStringContainsString('[REDACTED]', $dump);
    }
}
