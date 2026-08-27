<?php

declare(strict_types=1);

namespace Modules\Identity\Services;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionInterface;
use Modules\Identity\Contracts\AccessEvaluator;

/**
 * Resolves permissions and asset assignments.
 *
 * Uses the query builder rather than Eloquent relations on purpose: these two questions run on
 * every authorization check in the system, so they must be two indexed queries, not an ORM graph
 * traversal that lazy-loads roles and groups per request.
 *
 * Permission sets are cached per user; the cache is flushed by the `RoleChanged` listener, which
 * is also what invalidates that user's sessions.
 */
final readonly class DatabaseAccessEvaluator implements AccessEvaluator
{
    private const PERMISSION_CACHE_TTL_SECONDS = 300;

    private const REVEAL_ACCESS_LEVEL = 'reveal_credential';

    public function __construct(
        private ConnectionInterface $connection,
        private Cache $cache,
    ) {
    }

    public function hasPermission(string $userId, string $permissionSlug): bool
    {
        return in_array($permissionSlug, $this->permissionsFor($userId), strict: true);
    }

    public function canRevealAssetCredentials(string $userId, string $assetId): bool
    {
        // Not cached: an assignment revocation must take effect immediately, and this is a single
        // indexed lookup against asset_assignments.
        return $this->connection->table('asset_assignments')
            ->where('asset_id', $assetId)
            ->where('access_level', self::REVEAL_ACCESS_LEVEL)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($query) => $query
                ->where('user_id', $userId)
                ->orWhereIn('group_id', $this->groupIdsFor($userId)))
            ->exists();
    }

    /**
     * @return list<string>
     */
    private function permissionsFor(string $userId): array
    {
        /** @var list<string> $permissions */
        $permissions = $this->cache->remember(
            "identity:permissions:{$userId}",
            self::PERMISSION_CACHE_TTL_SECONDS,
            fn (): array => $this->connection->table('user_role')
                ->join('role_permission', 'role_permission.role_id', '=', 'user_role.role_id')
                ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
                ->where('user_role.user_id', $userId)
                ->distinct()
                ->pluck('permissions.slug')
                ->all(),
        );

        return $permissions;
    }

    /**
     * @return list<string>
     */
    private function groupIdsFor(string $userId): array
    {
        /** @var list<string> $groupIds */
        $groupIds = $this->connection->table('group_user')
            ->where('user_id', $userId)
            ->pluck('group_id')
            ->all();

        return $groupIds;
    }
}
