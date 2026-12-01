<?php
declare(strict_types=1);

RBAC::requirePermission('roles.manage_permissions');

$db = Database::getInstance();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$role = $db->fetchOne('SELECT * FROM roles WHERE id = ?', [$id]);

if (!$role) {
    flash('error', 'Role tidak ditemukan.');
    redirect(url('roles'));
}

$currentUser = Auth::user();
if (($role['slug'] ?? '') === 'super_admin' && ($currentUser['role_slug'] ?? '') !== 'super_admin') {
    Logger::log('access_denied', 'roles', $id, "Upaya ubah matriks RBAC Super Admin oleh {$currentUser['full_name']}.");
    http_response_code(403);
    $requiredPermission = 'super_admin';
    require dirname(__DIR__, 2) . '/views/layouts/403.php';
    exit;
}

$groupedPermissions = RBAC::getAllPermissionsGrouped();
$totalPermsCount = 0;
foreach ($groupedPermissions as $permsList) {
    $totalPermsCount += count($permsList);
}
$lockedSlugs = $role['slug'] === 'super_admin'
    ? ['dashboard.view', 'roles.view', 'roles.manage_permissions']
    : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();
    $selected = isset($_POST['permissions']) && is_array($_POST['permissions'])
        ? array_map('intval', $_POST['permissions'])
        : [];

    // Pengaman khusus Super Admin agar tidak mengunci diri sendiri dari pengaturan RBAC
    if ($role['slug'] === 'super_admin') {
        $lockedRows = $db->query("SELECT id FROM permissions WHERE slug IN ('dashboard.view', 'roles.view', 'roles.manage_permissions')");
        foreach ($lockedRows as $lr) {
            $selected[] = (int) $lr['id'];
        }
    }

    RBAC::syncRolePermissions($id, $selected);
    $newCount = count(array_unique(array_filter($selected, static fn($v) => $v > 0)));
    Logger::log('rbac_update', 'roles', $id, "Memperbarui matriks RBAC untuk role {$role['name']} ({$newCount} izin aktif).");
    flash('success', "Matriks hak akses RBAC untuk role {$role['name']} berhasil disimpan ({$newCount} izin aktif).");
    redirect(url('role_permissions', ['id' => $id]));
}

$currentPermIds = RBAC::getRolePermissionIds($id);
$currentSet = array_flip($currentPermIds);

$pageTitle = 'Matriks RBAC — ' . $role['name'];
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <div style="display:flex;align-items:center;gap:10px;margin-bottom:4px;">
            <?= roleBadge((string) $role['slug'], (string) $role['name']) ?>
            <span class="badge badge-slate" id="rbacSelectedCount"><?= count($currentPermIds) ?> / <?= $totalPermsCount ?> izin aktif</span>
        </div>
        <h2>Pengelolaan Matriks Hak Akses (RBAC)</h2>
        <p class="page-subtitle">Centang hak akses granular yang diberikan kepada role <strong><?= e($role['name']) ?></strong>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('roles')) ?>">&larr; Daftar Role</a>
    </div>
</div>

<?php if ($role['slug'] === 'super_admin'): ?>
    <div class="alert alert-info">
        <span>Catatan Keamanan: Untuk mencegah penguncian akses sistem, izin <code>dashboard.view</code>, <code>roles.view</code>, dan <code>roles.manage_permissions</code> pada <strong>Super Admin</strong> dipertahankan otomatis.</span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('role_permissions', ['id' => $id])) ?>">
    <?= CSRF::field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="card">
        <div class="card-header">
            <h3>Daftar Izin Berdasarkan Modul</h3>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button type="button" class="btn btn-outline btn-xs" id="rbacCheckAll">Pilih Semua</button>
                <button type="button" class="btn btn-outline btn-xs" id="rbacUncheckAll">Kosongkan Semua</button>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Matriks RBAC</button>
            </div>
        </div>
        <div class="card-body">
            <?php foreach ($groupedPermissions as $moduleName => $perms): ?>
                <?php
                    $modSlug = slugify($moduleName);
                    $allChecked = true;
                    foreach ($perms as $p) {
                        if (!isset($currentSet[(int) $p['id']])) {
                            $allChecked = false;
                            break;
                        }
                    }
                ?>
                <div class="rbac-module-card">
                    <div class="rbac-module-head">
                        <span class="rbac-module-title"><?= e($moduleName) ?> (<?= count($perms) ?> izin)</span>
                        <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;cursor:pointer;">
                            <input type="checkbox" class="rbac-module-toggle" data-module="<?= e($modSlug) ?>" <?= $allChecked ? 'checked' : '' ?>>
                            Pilih Semua Modul
                        </label>
                    </div>
                    <div class="rbac-perm-grid">
                        <?php foreach ($perms as $p): ?>
                            <?php
                                $isLocked = in_array((string) $p['slug'], $lockedSlugs, true);
                                $checked = $isLocked || isset($currentSet[(int) $p['id']]);
                            ?>
                            <label class="rbac-perm-item<?= $isLocked ? ' is-locked' : '' ?>">
                                <input type="checkbox"
                                       class="rbac-perm-cb"
                                       data-module="<?= e($modSlug) ?>"
                                       <?= $isLocked ? 'data-locked="1" disabled' : 'name="permissions[]" value="' . (int) $p['id'] . '"' ?>
                                       <?= $checked ? 'checked' : '' ?>>
                                <?php if ($isLocked): ?>
                                    <input type="hidden" name="permissions[]" value="<?= (int) $p['id'] ?>">
                                <?php endif; ?>
                                <span>
                                    <span class="rbac-perm-name"><?= e($p['name']) ?><?php if ($isLocked): ?> <span class="badge badge-slate" style="margin-left:4px;font-size:10px;padding:1px 6px;">Dikunci</span><?php endif; ?></span>
                                    <span class="rbac-perm-slug"><?= e($p['slug']) ?></span>
                                    <span class="rbac-perm-desc"><?= e($p['description']) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="form-actions" style="margin-top:8px;">
                <button type="submit" class="btn btn-primary">Simpan Perubahan Hak Akses</button>
                <a class="btn btn-outline" href="<?= e(url('roles')) ?>">Kembali</a>
            </div>
        </div>
    </div>
</form>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
