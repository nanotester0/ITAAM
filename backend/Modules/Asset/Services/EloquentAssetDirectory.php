<?php

declare(strict_types=1);

namespace Modules\Asset\Services;

use Modules\Asset\Contracts\AssetDirectory;
use Modules\Asset\DataTransferObjects\AssetSummary;
use Modules\Asset\Models\Asset;

/**
 * The Asset module's implementation of its own published contract.
 *
 * This class is the translation layer that keeps the boundary honest: it is the only place an
 * Eloquent Asset becomes a plain DTO, so no other module can ever hold a live model.
 */
final readonly class EloquentAssetDirectory implements AssetDirectory
{
    public function findSummary(string $assetId): ?AssetSummary
    {
        $asset = Asset::query()
            ->select(['id', 'name', 'asset_type', 'environment', 'is_active'])
            ->find($assetId);

        return $asset === null ? null : new AssetSummary(
            id: $asset->id,
            name: $asset->name,
            type: $asset->asset_type,
            environment: $asset->environment,
            isActive: $asset->is_active,
        );
    }
}
