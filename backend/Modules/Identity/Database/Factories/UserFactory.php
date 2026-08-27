<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Identity\Enums\RoleSlug;
use Modules\Identity\Enums\UserStatus;
use Modules\Identity\Models\User;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => $this->faker->unique()->userName(),
            'email' => $this->faker->unique()->safeEmail(),
            'password_hash' => Hash::make('correct-horse-battery-staple'),
            'status' => UserStatus::Active->value,
            'preferred_locale' => 'en',
            'is_mfa_enforced' => false,
        ];
    }

    public function withRole(RoleSlug $role): self
    {
        return $this->afterCreating(function (User $user) use ($role): void {
            $roleId = DB::table('roles')->where('slug', $role->value)->value('id');

            DB::table('user_role')->insert([
                'user_id' => $user->id,
                'role_id' => $roleId,
                'granted_by' => $user->id,
                'granted_at' => now(),
            ]);
        });
    }

    /**
     * Marks the session as having completed the TOTP challenge.
     *
     * Without this a request is a *partial* session and the `mfa.verified` middleware rejects it —
     * which is itself asserted by one of the feature tests.
     */
    public function mfaVerified(): self
    {
        return $this->afterCreating(
            fn (User $user): mixed => session()->put("mfa.verified.{$user->id}", true),
        );
    }

    public function locked(): self
    {
        return $this->state(fn (): array => [
            'status' => UserStatus::Locked->value,
            'locked_until' => now()->addHour(),
            'failed_attempt_count' => 5,
        ]);
    }
}
