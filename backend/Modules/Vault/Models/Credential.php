<?php

declare(strict_types=1);

namespace Modules\Vault\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Vault\Database\Factories\CredentialFactory;
use Illuminate\Support\Str;
use Modules\Vault\Enums\CredentialType;
use Modules\Vault\ValueObjects\EncryptedPayload;

/**
 * A stored, enveloped secret belonging to exactly one asset.
 *
 * This model deliberately has no plaintext attribute and no accessor that decrypts. It cannot leak
 * a secret through `toArray()`, a debug dump, or a wildcard API resource, because it never holds
 * one. Decryption is reachable only through EnvelopeEncryptionService.
 *
 * @property string $id
 * @property string $asset_id
 * @property string $label
 * @property CredentialType $credential_type
 * @property string|null $username_hint
 * @property string $ciphertext
 * @property string $iv
 * @property string $auth_tag
 * @property string $wrapped_dek
 * @property string $kek_version
 * @property int $version
 * @property \Illuminate\Support\Carbon|null $rotated_at
 * @property \Illuminate\Support\Carbon|null $expires_at
 */
final class Credential extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'credentials';

    /** Writes go through CredentialWriter; mass assignment on a vault table is never acceptable. */
    protected $guarded = ['*'];

    /**
     * Second barrier behind "the model holds no plaintext": even the ciphertext columns are
     * withheld from any accidental serialisation.
     *
     * @var list<string>
     */
    protected $hidden = ['ciphertext', 'iv', 'auth_tag', 'wrapped_dek'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credential_type' => CredentialType::class,
            'version' => 'integer',
            'rotated_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
        ];
    }

    public function payload(): EncryptedPayload
    {
        return new EncryptedPayload(
            ciphertext: $this->ciphertext,
            iv: $this->iv,
            authTag: $this->auth_tag,
            wrappedDek: $this->wrapped_dek,
            kekVersion: $this->kek_version,
        );
    }

    /**
     * Binds the ciphertext to this specific row and revision.
     *
     * An attacker with database write access cannot move a high-privilege credential's ciphertext
     * into a low-privilege row: the GCM tag is computed over this value and verification fails.
     */
    public function additionalAuthenticatedData(): string
    {
        return sprintf('credential:%s:v%d', $this->id, $this->version);
    }

    /**
     * UUID v7 keeps primary-key inserts at the right edge of the B-tree, which matters once the
     * table carries tens of thousands of rows.
     */
    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    /**
     * Laravel's convention resolves factories under `Database\Factories`; modules keep theirs
     * alongside the model they build, so the mapping is declared explicitly.
     */
    protected static function newFactory(): Factory
    {
        return CredentialFactory::new();
    }
}
