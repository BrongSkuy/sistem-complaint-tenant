<?php
declare(strict_types=1);

$db = Database::getInstance();
$currentUser = Auth::user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;

RBAC::requirePermission($isEdit ? 'users.edit' : 'users.create');

$targetUser = $isEdit ? $db->fetchOne('SELECT u.*, r.slug AS role_slug FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id]) : null;
if ($isEdit && !$targetUser) {
    flash('error', 'Pengguna tidak ditemukan.');
    redirect(url('users'));
}

$isSuperAdmin = ($currentUser['role_slug'] ?? '') === 'super_admin';

// Proteksi eskalasi hak akses: non-Super Admin tidak boleh mengedit akun Super Admin
if ($isEdit && !$isSuperAdmin && ($targetUser['role_slug'] ?? '') === 'super_admin') {
    Logger::log('access_denied', 'users', $id, "Upaya akses edit akun Super Admin oleh {$currentUser['full_name']} ({$currentUser['role_name']}).");
    http_response_code(403);
    $requiredPermission = 'super_admin';
    require dirname(__DIR__, 2) . '/views/layouts/403.php';
    exit;
}

$roles = $isSuperAdmin
    ? $db->query('SELECT id, name, slug FROM roles ORDER BY id ASC')
    : $db->query("SELECT id, name, slug FROM roles WHERE slug != 'super_admin' ORDER BY id ASC");
$errors = [];
$old = [
    'full_name' => $targetUser['full_name'] ?? '',
    'username'  => $targetUser['username'] ?? '',
    'email'     => $targetUser['email'] ?? '',
    'phone'     => $targetUser['phone'] ?? '',
    'role_id'   => (int) ($targetUser['role_id'] ?? 4),
    'is_active' => isset($targetUser['is_active']) ? (int) $targetUser['is_active'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['full_name'] = trim((string) ($_POST['full_name'] ?? ''));
    $old['username']  = strtolower(trim((string) ($_POST['username'] ?? '')));
    $old['email']     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $old['phone']     = trim((string) ($_POST['phone'] ?? ''));
    $old['role_id']   = (int) ($_POST['role_id'] ?? 0);
    $old['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $password         = (string) ($_POST['password'] ?? '');

    if ($old['full_name'] === '' || mb_strlen($old['full_name']) > 120) $errors[] = 'Nama lengkap wajib diisi (maks 120 karakter).';
    if ($old['username'] === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $old['username'])) {
        $errors[] = 'Username minimal 3 karakter (huruf kecil, angka, titik, strip, atau underscore).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 120) $errors[] = 'Format email tidak valid (maks 120 karakter).';
    if (mb_strlen($old['phone']) > 30) $errors[] = 'Nomor telepon maksimal 30 karakter.';
    if ($old['role_id'] <= 0) {
        $errors[] = 'Role wajib dipilih.';
    } else {
        $chosenRole = $db->fetchOne('SELECT id, slug FROM roles WHERE id = ?', [$old['role_id']]);
        if (!$chosenRole) {
            $errors[] = 'Role yang dipilih tidak ditemukan.';
        } elseif (!$isSuperAdmin && $chosenRole['slug'] === 'super_admin') {
            $errors[] = 'Anda tidak berwenang menetapkan role Super Admin.';
        }
    }
    if (!$isEdit && strlen($password) < 6) $errors[] = 'Password wajib diisi minimal 6 karakter.';
    if ($isEdit && $password !== '' && strlen($password) < 6) $errors[] = 'Password baru minimal 6 karakter.';
    if ($isEdit && $id === (int) $currentUser['id']) {
        if ($old['is_active'] === 0) {
            $errors[] = 'Anda tidak dapat menonaktifkan akun sendiri.';
        }
        if ($old['role_id'] !== (int) $currentUser['role_id']) {
            $errors[] = 'Anda tidak dapat mengubah role akun yang sedang digunakan.';
        }
    }

    $dupUser = $db->fetchOne('SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ?', [$old['username'], $id]);
    if ($dupUser) $errors[] = 'Username sudah digunakan akun lain.';

    $dupEmail = $db->fetchOne('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ?', [$old['email'], $id]);
    if ($dupEmail) $errors[] = 'Email sudah digunakan akun lain.';

    if (empty($errors)) {
        $ts = now();
        if ($isEdit) {
            if ($password !== '') {
                $newHash = password_hash($password, PASSWORD_BCRYPT);
                $db->execute(
                    'UPDATE users SET role_id = ?, full_name = ?, username = ?, email = ?, phone = ?, password_hash = ?, is_active = ?, updated_at = ? WHERE id = ?',
                    [$old['role_id'], $old['full_name'], $old['username'], $old['email'], $old['phone'], $newHash, $old['is_active'], $ts, $id]
                );
                if ($id === (int) $currentUser['id']) {
                    Auth::refreshPasswordSignature($newHash);
                }
            } else {
                $db->execute(
                    'UPDATE users SET role_id = ?, full_name = ?, username = ?, email = ?, phone = ?, is_active = ?, updated_at = ? WHERE id = ?',
                    [$old['role_id'], $old['full_name'], $old['username'], $old['email'], $old['phone'], $old['is_active'], $ts, $id]
                );
            }
            Logger::log('update', 'users', $id, "Mengubah akun pengguna {$old['full_name']} ({$old['email']}).");
            flash('success', "Pengguna {$old['full_name']} berhasil diperbarui.");
        } else {
            $newId = $db->insert(
                'INSERT INTO users (role_id, full_name, username, email, phone, password_hash, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$old['role_id'], $old['full_name'], $old['username'], $old['email'], $old['phone'], password_hash($password, PASSWORD_BCRYPT), $old['is_active'], $ts, $ts]
            );
            Logger::log('create', 'users', $newId, "Menambahkan pengguna baru {$old['full_name']} ({$old['email']}).");
            flash('success', "Pengguna {$old['full_name']} berhasil ditambahkan.");
        }
        redirect(url('users'));
    }
}

$pageTitle = $isEdit ? 'Edit Pengguna' : 'Tambah Pengguna Baru';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2><?= e($pageTitle) ?></h2>
        <p class="page-subtitle">Atur data akun pengguna dan tetapkan role RBAC-nya.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('users')) ?>">&larr; Kembali</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Informasi Akun Pengguna</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('user_form', $isEdit ? ['id' => $id] : [])) ?>">
            <?= CSRF::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="usrFullName">Nama Lengkap <span class="req">*</span></label>
                    <input type="text" id="usrFullName" name="full_name" class="form-control" value="<?= e($old['full_name']) ?>" maxlength="120" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="usrUsername">Username <span class="req">*</span></label>
                    <input type="text" id="usrUsername" name="username" class="form-control" value="<?= e($old['username']) ?>" maxlength="40" placeholder="contoh: budi_teknisi" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="usrEmail">Alamat Email <span class="req">*</span></label>
                    <input type="email" id="usrEmail" name="email" class="form-control" value="<?= e($old['email']) ?>" maxlength="120" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="usrPhone">No. Telepon / WhatsApp</label>
                    <input type="text" id="usrPhone" name="phone" class="form-control" value="<?= e($old['phone']) ?>" maxlength="30" placeholder="08xx-xxxx-xxxx">
                </div>
                <div class="form-group">
                    <label class="form-label" for="usrRole">Role (RBAC) <span class="req">*</span></label>
                    <select id="usrRole" name="role_id" class="form-control" required>
                        <?php foreach ($roles as $r): ?>
                            <option value="<?= (int) $r['id'] ?>" <?= $old['role_id'] === (int) $r['id'] ? 'selected' : '' ?>>
                                <?= e($r['name']) ?> (<?= e($r['slug']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="usrPass">Password <?= $isEdit ? '(Kosongkan jika tidak diubah)' : '<span class="req">*</span>' ?></label>
                    <div class="password-wrap">
                        <input type="password" id="usrPass" name="password" class="form-control" <?= $isEdit ? '' : 'required' ?> minlength="6" placeholder="<?= $isEdit ? 'Isi hanya untuk reset password' : 'Minimal 6 karakter' ?>">
                        <button type="button" class="password-toggle" data-password-toggle="usrPass" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <div class="form-group full-span">
                    <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                        <input type="checkbox" name="is_active" value="1" <?= $old['is_active'] === 1 ? 'checked' : '' ?>>
                        Akun aktif (dapat login ke sistem)
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Buat Pengguna' ?></button>
                <a class="btn btn-outline" href="<?= e(url('users')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
