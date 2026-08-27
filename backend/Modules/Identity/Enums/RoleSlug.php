<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

/**
 * The three roles mandated by the permission matrix in the specification.
 *
 * `is_system` is true for all of them in the database: they cannot be deleted, because deleting
 * Administrator would permanently lock the organisation out of its own vault.
 */
enum RoleSlug: string
{
    case Administrator = 'administrator';
    case PasswordUser = 'password_user';
    case Auditor = 'auditor';

    /**
     * The seeded permission matrix. This method is the executable form of the specification table.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => Permission::cases(),
            self::PasswordUser => [
                Permission::ViewAssetMetadata,
                Permission::RevealCredential,
                Permission::CopyCredential,
            ],
            self::Auditor => [
                Permission::ViewAssetMetadata,
                Permission::ViewAuditLog,
                Permission::ExportAuditLog,
            ],
        };
    }

    /**
     * Administrators must always hold a second factor; the setting is not admin-overridable.
     */
    public function isMfaMandatory(): bool
    {
        return $this === self::Administrator;
    }
}
