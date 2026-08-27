<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;
use Modules\Identity\Database\Factories\UserFactory;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Enums\UserStatus;

/**
 * An organisational user.
 *
 * @property string $id
 * @property string $username
 * @property string $email
 * @property string $password_hash
 * @property UserStatus $status
 * @property string $preferred_locale
 * @property bool $is_mfa_enforced
 * @property int $failed_attempt_count
 * @property \Illuminate\Support\Carbon|null $locked_until
 */
final class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'users';

    /** @var list<string> */
    protected $fillable = ['username', 'email', 'status', 'preferred_locale', 'is_mfa_enforced'];

    /**
     * Belt and braces: the hash is not a secret in the vault sense, but it must never appear in an
     * API response, and `$hidden` is the cheapest way to guarantee that.
     *
     * @var list<string>
     */
    protected $hidden = ['password_hash', 'remember_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UserStatus::class,
            'is_mfa_enforced' => 'boolean',
            'failed_attempt_count' => 'integer',
            'locked_until' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role');
    }

    /**
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_user');
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    protected static function newFactory(): Factory
    {
        return UserFactory::new();
    }
}
