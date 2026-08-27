<?php

declare(strict_types=1);

namespace Modules\Asset\Contracts;

use Modules\Asset\DataTransferObjects\AssetSummary;

/**
 * Asset's public read surface. The only way another module may learn that an asset exists.
 */
interface AssetDirectory
{
    /**
     * Returns null for unknown or soft-deleted assets.
     */
    public function findSummary(string $assetId): ?AssetSummary;
}
