<?php

declare(strict_types=1);

namespace Modules\System\Contracts;

use Modules\System\Enums\SettingKey;

/**
 * Typed access to admin-configurable settings, cached in Redis and invalidated on write.
 *
 * Exists so that domain code never calls `config()` with a stringly-typed key: settings that an
 * administrator can change at runtime are data, not configuration files.
 */
interface SettingsRepository
{
    public function integer(SettingKey $key): int;

    public function boolean(SettingKey $key): bool;

    public function string(SettingKey $key): string;
}
