<?php

declare(strict_types=1);

namespace Modules\System\Enums;

/**
 * Every runtime-configurable setting, with its default. Defaults come from the specification.
 */
enum SettingKey: string
{
    case SessionIdleTimeoutMinutes = 'auth.session.idle_timeout_minutes';
    case SessionAbsoluteLifetimeHours = 'auth.session.absolute_lifetime_hours';
    case ConcurrentSessionLimit = 'auth.session.concurrent_limit';
    case FailedAttemptsBeforeLockout = 'auth.lockout.failed_attempts';
    case LockoutBaseBackoffSeconds = 'auth.lockout.base_backoff_seconds';

    case CredentialAutoHideSeconds = 'vault.reveal.auto_hide_seconds';
    case RevealRateLimitPerMinute = 'vault.reveal.rate_limit_per_minute';

    case AuditRetentionDays = 'audit.retention_days';

    case DefaultLocale = 'i18n.default_locale';

    /**
     * @return int|bool|string
     */
    public function default(): int|bool|string
    {
        return match ($this) {
            self::SessionIdleTimeoutMinutes => 15,
            self::SessionAbsoluteLifetimeHours => 8,
            self::ConcurrentSessionLimit => 3,
            self::FailedAttemptsBeforeLockout => 5,
            self::LockoutBaseBackoffSeconds => 30,
            self::CredentialAutoHideSeconds => 30,
            self::RevealRateLimitPerMinute => 10,
            self::AuditRetentionDays => 730,
            self::DefaultLocale => 'en',
        };
    }
}
