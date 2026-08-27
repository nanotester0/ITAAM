<?php

declare(strict_types=1);

namespace Modules\Audit\Enums;

enum AuditOutcome: string
{
    case Success = 'success';
    case Failure = 'failure';
}
