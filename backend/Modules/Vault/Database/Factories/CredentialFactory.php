<?php

declare(strict_types=1);

namespace Modules\Vault\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Vault\Contracts\KeyManagementService;
use Modules\Vault\Enums\CredentialType;
use Modules\Vault\Models\Credential;
use Modules\Vault\Services\EnvelopeEncryptionService;
use Modules\Vault\ValueObjects\SecretString;

/**
 * @extends Factory<Credential>
 */
final class CredentialFactory extends Factory
{
    protected $model = Credential::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label' => $this->faker->words(3, asText: true),
            'credential_type' => CredentialType::Password->value,
            'username_hint' => $this->faker->userName(),
            'version' => 1,
        ];
    }

    /**
     * Encrypts a known plaintext through the real encryption service.
     *
     * Using the production code path rather than hand-writing ciphertext means a factory can never
     * produce a row the application cannot decrypt — the test fixture and the implementation
     * cannot drift apart.
     */
    public function withPlaintext(string $plaintext): self
    {
        return $this->afterMaking(function (Credential $credential) use ($plaintext): void {
            $encryption = new EnvelopeEncryptionService(app(KeyManagementService::class));
            $secret = new SecretString($plaintext);

            try {
                $payload = $encryption->encrypt($secret, $credential->additionalAuthenticatedData());
            } finally {
                $secret->wipe();
            }

            $credential->forceFill($payload->toDatabaseColumns());
        });
    }

    public function expired(): self
    {
        return $this->state(fn (): array => ['expires_at' => now()->subDay()]);
    }
}
