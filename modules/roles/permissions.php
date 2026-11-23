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

$groupedPermissions = RBAC::getAllPermissionsGrouped();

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
            <span class="badge badge-slate" id="rbacSelectedCount"><?= count($currentPermIds) ?> izin aktif</span>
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
                            <?php $checked = isset($currentSet[(int) $p['id']]); ?>
                            <label class="rbac-perm-item">
                                <input type="checkbox"
                                       class="rbac-perm-cb"
                                       data-module="<?= e($modSlug) ?>"
                                       name="permissions[]"
                                       value="<?= (int) $p['id'] ?>"
                                       <?= $checked ? 'checked' : '' ?>>
                                <span>
                                    <span class="rbac-perm-name"><?= e($p['name']) ?></span>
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
