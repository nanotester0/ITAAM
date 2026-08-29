<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Enums\Permission;
use Modules\Identity\Enums\RoleSlug;

/**
 * Seeds the permission matrix from the specification.
 *
 * The matrix lives in `RoleSlug::permissions()`, so this seeder contains no policy decisions of
 * its own — it only projects the enum into the database. Re-running it is safe and converges the
 * database onto whatever the enum currently says, which makes the enum the single source of truth.
 */
final class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissionIds = $this->seedPermissions();

        collect(RoleSlug::cases())->each(
            fn (RoleSlug $role): mixed => $this->seedRole($role, $permissionIds),
        );
    }

    /**
     * @return array<string, string> permission slug => id
     */
    private function seedPermissions(): array
    {
        $rows = collect(Permission::cases())->map(fn (Permission $permission): array => [
            'id' => (string) Str::uuid7(),
            'slug' => $permission->value,
            'module' => Str::before($permission->value, '.'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('permissions')->upsert($rows->all(), ['slug'], ['module', 'updated_at']);

        return DB::table('permissions')->pluck('id', 'slug')->all();
    }

    /**
     * @param  array<string, string>  $permissionIds
     */
    private function seedRole(RoleSlug $role, array $permissionIds): void
    {
        DB::table('roles')->upsert(
            [[
                'id' => (string) Str::uuid7(),
                'slug' => $role->value,
                'is_system' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['slug'],
            ['is_system', 'updated_at'],
        );

        $roleId = DB::table('roles')->where('slug', $role->value)->value('id');

        $grants = collect($role->permissions())->map(fn (Permission $permission): array => [
            'role_id' => $roleId,
            'permission_id' => $permissionIds[$permission->value],
        ]);

        // Revoked permissions must actually disappear, so the grant set is replaced wholesale
        // rather than merged.
        DB::table('role_permission')->where('role_id', $roleId)->delete();
        DB::table('role_permission')->insert($grants->all());
    }
}
