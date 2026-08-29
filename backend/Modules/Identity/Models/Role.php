<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Identity\Enums\RoleSlug;

/**
 * @property string $id
 * @property RoleSlug $slug
 * @property bool $is_system
 */
final class Role extends Model
{
    use HasUuids;

    protected $table = 'roles';

    /** @var list<string> */
    protected $fillable = ['slug', 'is_system'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['slug' => RoleSlug::class, 'is_system' => 'boolean'];
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }
}
