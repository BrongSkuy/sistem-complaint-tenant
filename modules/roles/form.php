<?php
declare(strict_types=1);

$db = Database::getInstance();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;

RBAC::requirePermission($isEdit ? 'roles.edit' : 'roles.create');

$role = $isEdit ? $db->fetchOne('SELECT * FROM roles WHERE id = ?', [$id]) : null;
if ($isEdit && !$role) {
    flash('error', 'Role tidak ditemukan.');
    redirect(url('roles'));
}

$currentUser = Auth::user();
if ($isEdit && ($role['slug'] ?? '') === 'super_admin' && ($currentUser['role_slug'] ?? '') !== 'super_admin') {
    Logger::log('access_denied', 'roles', $id, "Upaya edit role Super Admin oleh {$currentUser['full_name']}.");
    http_response_code(403);
    $requiredPermission = 'super_admin';
    require dirname(__DIR__, 2) . '/views/layouts/403.php';
    exit;
}

$errors = [];
$old = [
    'name'        => $role['name'] ?? '',
    'slug'        => $role['slug'] ?? '',
    'description' => $role['description'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['name']        = trim((string) ($_POST['name'] ?? ''));
    $old['description'] = trim((string) ($_POST['description'] ?? ''));
    $isSystem = $isEdit && (int) $role['is_system'] === 1;
    $old['slug'] = $isSystem ? (string) $role['slug'] : slugify((string) ($_POST['slug'] ?: $old['name']));

    if ($old['name'] === '' || mb_strlen($old['name']) > 80) $errors[] = 'Nama role wajib diisi (maks 80 karakter).';
    if ($old['slug'] === '' || mb_strlen($old['slug']) > 60) $errors[] = 'Slug role tidak valid (maks 60 karakter).';
    if (mb_strlen($old['description']) > 255) $errors[] = 'Deskripsi role maksimal 255 karakter.';

    $dup = $db->fetchOne('SELECT id FROM roles WHERE LOWER(slug) = LOWER(?) AND id != ?', [$old['slug'], $id]);
    if ($dup) $errors[] = 'Slug role "' . $old['slug'] . '" sudah terdaftar.';

    if (empty($errors)) {
        $ts = now();
        if ($isEdit) {
            $db->execute(
                'UPDATE roles SET name = ?, slug = ?, description = ?, updated_at = ? WHERE id = ?',
                [$old['name'], $old['slug'], $old['description'], $ts, $id]
            );
            Logger::log('update', 'roles', $id, "Mengubah data role {$old['name']} ({$old['slug']}).");
            flash('success', "Role {$old['name']} berhasil diperbarui.");
            redirect(url('roles'));
        } else {
            $newId = $db->insert(
                'INSERT INTO roles (name, slug, description, is_system, created_at, updated_at) VALUES (?, ?, ?, 0, ?, ?)',
                [$old['name'], $old['slug'], $old['description'], $ts, $ts]
            );
            // Berikan izin default minimal dashboard.view agar akun baru bisa login ke dashboard
            $dashPerm = $db->fetchColumn("SELECT id FROM permissions WHERE slug = 'dashboard.view'");
            if ($dashPerm) {
                $db->execute('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$newId, (int) $dashPerm]);
            }
            Logger::log('create', 'roles', $newId, "Membuat role kustom baru {$old['name']} ({$old['slug']}).");
            flash('success', "Role {$old['name']} berhasil dibuat. Silakan atur hak akses RBAC-nya.");
            redirect(url('role_permissions', ['id' => $newId]));
        }
    }
}

$pageTitle = $isEdit ? 'Edit Role' : 'Tambah Role Kustom';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2><?= e($pageTitle) ?></h2>
        <p class="page-subtitle">Definisikan peran pengguna baru untuk pengelolaan RBAC.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('roles')) ?>">&larr; Kembali</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Data Role</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('role_form', $isEdit ? ['id' => $id] : [])) ?>">
            <?= CSRF::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="roleName">Nama Role <span class="req">*</span></label>
                    <input type="text" id="roleName" name="name" class="form-control" value="<?= e($old['name']) ?>" maxlength="80" placeholder="Contoh: Customer Service / Auditor" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="roleSlug">Slug Identitas</label>
                    <input type="text" id="roleSlug" name="slug" class="form-control" value="<?= e($old['slug']) ?>" maxlength="60" placeholder="otomatis jika dikosongkan" <?= ($isEdit && (int) $role['is_system'] === 1) ? 'readonly' : '' ?>>
                    <div class="form-hint"><?= ($isEdit && (int) $role['is_system'] === 1) ? 'Slug role sistem tidak dapat diubah.' : 'Huruf kecil dan underscore, misal: customer_service.' ?></div>
                </div>
                <div class="form-group full-span">
                    <label class="form-label" for="roleDesc">Deskripsi Tugas &amp; Tanggung Jawab</label>
                    <textarea id="roleDesc" name="description" class="form-control" rows="3" maxlength="255"><?= e($old['description']) ?></textarea>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Buat Role & Atur Izin' ?></button>
                <a class="btn btn-outline" href="<?= e(url('roles')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
