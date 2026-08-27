<?php

declare(strict_types=1);

namespace Modules\Asset\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Modules\Asset\Database\Factories\AssetFactory;
use Modules\Asset\Enums\AssetType;

/**
 * An IT asset: network hardware, a server, a cloud account, or an application.
 *
 * Internal to the Asset module. Other modules receive an AssetSummary DTO through AssetDirectory
 * and never see this class — which is what prevents them from lazy-loading relations or mutating
 * state across a module boundary.
 *
 * @property string $id
 * @property string $name
 * @property AssetType $asset_type
 * @property string $environment
 * @property string|null $category_id
 * @property string|null $host_address
 * @property int|null $port
 * @property string $criticality
 * @property array<string, mixed> $metadata
 * @property bool $is_active
 */
final class Asset extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $table = 'assets';

    /** @var list<string> */
    protected $fillable = [
        'name', 'asset_type', 'environment', 'category_id',
        'host_address', 'port', 'criticality', 'metadata', 'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'asset_type' => AssetType::class,
            'metadata' => 'array',
            'is_active' => 'boolean',
            'port' => 'integer',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) Str::uuid7();
    }

    protected static function newFactory(): Factory
    {
        return AssetFactory::new();
    }
}
