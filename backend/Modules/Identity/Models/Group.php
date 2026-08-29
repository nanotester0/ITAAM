<?php

declare(strict_types=1);

namespace Modules\Identity\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A team or department. Groups exist so that asset assignments scale with organisational
 * structure rather than requiring a per-user grant for every asset.
 *
 * @property string $id
 * @property string $name
 */
final class Group extends Model
{
    use HasUuids;

    protected $table = 'groups';

    /** @var list<string> */
    protected $fillable = ['name'];
}
