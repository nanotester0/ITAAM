<?php

declare(strict_types=1);

namespace Modules\Asset\Enums;

enum AssetType: string
{
    case NetworkDevice = 'network_device';
    case Server = 'server';
    case CloudAccount = 'cloud_account';
    case Application = 'application';

    public function translationKey(): string
    {
        return 'asset:type.'.$this->value;
    }
}
