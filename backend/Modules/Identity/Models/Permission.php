<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $slug
 * @property string $module
 */
final class Permission extends Model
{
    use HasUuids;

    protected $table = 'permissions';

    /** @var list<string> */
    protected $fillable = ['slug', 'module'];
}
