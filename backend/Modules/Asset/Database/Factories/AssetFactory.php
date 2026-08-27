<?php

declare(strict_types=1);

namespace Modules\Asset\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Asset\Enums\AssetType;
use Modules\Asset\Models\Asset;
use Modules\Identity\Models\User;

/**
 * @extends Factory<Asset>
 */
final class AssetFactory extends Factory
{
    protected $model = Asset::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->domainWord().'-'.$this->faker->numberBetween(1, 99),
            'asset_type' => AssetType::Server->value,
            'environment' => 'production',
            'host_address' => $this->faker->localIpv4(),
            'criticality' => 'high',
            'metadata' => [],
            'is_active' => true,
            'created_by' => User::factory(),
        ];
    }

    /**
     * Grants the user an unexpired reveal assignment — the condition CredentialPolicy checks.
     */
    public function assignedTo(User $user): self
    {
        return $this->afterCreating(function (Asset $asset) use ($user): void {
            DB::table('asset_assignments')->insert([
                'id' => (string) Str::uuid7(),
                'asset_id' => $asset->id,
                'user_id' => $user->id,
                'group_id' => null,
                'access_level' => 'reveal_credential',
                'expires_at' => null,
                'granted_by' => $user->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }
}
