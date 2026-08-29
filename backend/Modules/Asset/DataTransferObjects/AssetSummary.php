<?php

declare(strict_types=1);

namespace Modules\Asset\DataTransferObjects;

use Modules\Asset\Enums\AssetType;

/**
 * The non-secret projection of an asset that other modules are allowed to see.
 *
 * Returning a DTO rather than the Eloquent model is what enforces the module boundary: Vault
 * cannot lazy-load relations, mutate state, or reach into Asset's internals through this object.
 */
final readonly class AssetSummary
{
    public function __construct(
        public string $id,
        public string $name,
        public AssetType $type,
        public string $environment,
        public bool $isActive,
    ) {
    }
}
