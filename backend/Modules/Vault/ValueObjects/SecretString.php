<?php

declare(strict_types=1);

namespace Modules\Vault\ValueObjects;

use Modules\Vault\Exceptions\SecretAlreadyWipedException;
use Modules\Vault\Exceptions\SecretSerializationException;

/**
 * Holds decrypted credential plaintext for the shortest possible time.
 *
 * Security rationale: a raw PHP `string` can be interpolated into a log line, dumped by an
 * exception renderer, or serialised into a queue payload without anyone noticing at review time.
 * This type makes every one of those a hard failure and forces the single legitimate read to be
 * an explicit, greppable `->expose()` call.
 *
 * Deliberately NOT implementing: __toString, JsonSerializable, Arrayable, Jsonable.
 */
final class SecretString
{
    private ?string $value;

    public function __construct(string $value)
    {
        $this->value = $value;
    }

    /**
     * Returns the plaintext. Every call site must be justified in code review.
     *
     * @throws SecretAlreadyWipedException when the secret has already been zeroized
     */
    public function expose(): string
    {
        return $this->value ?? throw new SecretAlreadyWipedException();
    }

    /**
     * Overwrites the underlying buffer before releasing it.
     *
     * `sodium_memzero` writes over the actual string memory rather than merely dropping the
     * reference, which is the closest PHP offers to guaranteed erasure. Callers must invoke this
     * in a `finally` block so it runs even when serialisation throws.
     */
    public function wipe(): void
    {
        if ($this->value === null) {
            return;
        }

        sodium_memzero($this->value);
        $this->value = null;
    }

    public function isWiped(): bool
    {
        return $this->value === null;
    }

    /**
     * Guarantees `var_dump`, `dd()`, and Laravel's exception renderer cannot print the plaintext.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['value' => '[REDACTED]'];
    }

    /**
     * Blocks queue payloads, cache writes, and session storage from carrying plaintext.
     *
     * @return array<string, never>
     *
     * @throws SecretSerializationException always
     */
    public function __serialize(): array
    {
        throw new SecretSerializationException();
    }
}
