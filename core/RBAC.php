<?php
declare(strict_types=1);

/**
 * Database-Driven RBAC Engine.
 * Membaca izin langsung dari tabel `role_permissions` & `permissions` setiap request
 * sehingga perubahan matriks hak akses berlaku real-time tanpa perlu logout/edit kode.
 */
class RBAC
{
    /** @var array<int, array<string, bool>> */
    private static array $cache = [];

    public static function permissionsForRole(int $roleId): array
    {
        if (isset(self::$cache[$roleId])) {
            return self::$cache[$roleId];
        }

        $db = Database::getInstance();
        $rows = $db->query(
            'SELECT p.slug
             FROM role_permissions rp
             INNER JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = ?',
            [$roleId]
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['slug']] = true;
        }
        self::$cache[$roleId] = $map;
        return $map;
    }

    public static function primeRolePermissions(int $roleId, array $rows): void
    {
        $map = [];
        foreach ($rows as $row) {
            if (!empty($row['slug'])) {
                $map[(string) $row['slug']] = true;
            }
        }
        self::$cache[$roleId] = $map;
    }

    public static function hasPermission(string $slug): bool
    {
        $user = Auth::user();
        if ($user === null) {
            return false;
        }
        $perms = self::permissionsForRole((int) $user['role_id']);
        return !empty($perms[$slug]);
    }

    public static function hasAnyPermission(array $slugs): bool
    {
        foreach ($slugs as $slug) {
            if (self::hasPermission($slug)) {
                return true;
            }
        }
        return false;
    }

    public static function requirePermission(string $slug): void
    {
        Auth::requireAuth();
        if (!self::hasPermission($slug)) {
            $user = Auth::user();
            Logger::log(
                'access_denied',
                'rbac',
                $user ? (int) $user['id'] : null,
                sprintf(
                    'Akses ditolak (403) untuk izin "%s" pada halaman "%s" (Role: %s)',
                    $slug,
                    (string) ($_GET['page'] ?? 'unknown'),
                    $user['role_name'] ?? '-'
                )
            );
            http_response_code(403);
            $requiredPermission = $slug;
            $pageTitle = '403 — Akses Ditolak';
            require dirname(__DIR__) . '/views/layouts/403.php';
            exit;
        }
    }

    public static function requireAnyPermission(array $slugs): void
    {
        Auth::requireAuth();
        if (!self::hasAnyPermission($slugs)) {
            self::requirePermission($slugs[0] ?? 'unknown');
        }
    }

    public static function getRolePermissionIds(int $roleId): array
    {
        $db = Database::getInstance();
        $rows = $db->query('SELECT permission_id FROM role_permissions WHERE role_id = ?', [$roleId]);
        return array_map(static fn($r) => (int) $r['permission_id'], $rows);
    }

    public static function getAllPermissionsGrouped(): array
    {
        $db = Database::getInstance();
        $rows = $db->query('SELECT id, module, name, slug, description FROM permissions ORDER BY id ASC');
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[(string) $row['module']][] = $row;
        }
        return $grouped;
    }

    public static function syncRolePermissions(int $roleId, array $permissionIds): void
    {
        $db = Database::getInstance();
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $permissionIds), static fn($v) => $v > 0)));

        $statements = [
            ['sql' => 'DELETE FROM role_permissions WHERE role_id = ?', 'params' => [$roleId]],
        ];
        foreach ($cleanIds as $pid) {
            $statements[] = [
                'sql'    => 'INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)',
                'params' => [$roleId, $pid],
            ];
        }

        $db->executeBatch($statements);
        unset(self::$cache[$roleId]);
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
