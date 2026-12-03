<?php
declare(strict_types=1);

Auth::requireAuth();
$db = Database::getInstance();
$user = Auth::user();
$errors = [];
$oldProfile = [
    'full_name' => (string) $user['full_name'],
    'phone'     => (string) ($user['phone'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();
    $action = (string) ($_POST['action'] ?? 'profile');

    if ($action === 'profile') {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $oldProfile['full_name'] = $fullName;
        $oldProfile['phone'] = $phone;

        if ($fullName === '' || mb_strlen($fullName) > 120) {
            $errors[] = 'Nama lengkap wajib diisi (maks 120 karakter).';
        }
        if (mb_strlen($phone) > 30) {
            $errors[] = 'Nomor telepon maksimal 30 karakter.';
        }

        if (empty($errors)) {
            $db->execute(
                'UPDATE users SET full_name = ?, phone = ?, updated_at = ? WHERE id = ?',
                [$fullName, $phone, now(), (int) $user['id']]
            );
            Logger::log('update', 'profile', (int) $user['id'], 'Memperbarui informasi profil pribadi.');
            flash('success', 'Profil berhasil diperbarui.');
            redirect(url('profile'));
        }
    } elseif ($action === 'password') {
        $oldPass = (string) ($_POST['old_password'] ?? '');
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $row = $db->fetchOne('SELECT password_hash FROM users WHERE id = ?', [(int) $user['id']]);
        if (!$row || !password_verify($oldPass, (string) $row['password_hash'])) {
            $errors[] = 'Password lama tidak sesuai.';
        }
        if (strlen($newPass) < 6) {
            $errors[] = 'Password baru minimal 6 karakter.';
        }
        if ($newPass !== $confirm) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        }

        if (empty($errors)) {
            $newHash = password_hash($newPass, PASSWORD_BCRYPT);
            $db->execute(
                'UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?',
                [$newHash, now(), (int) $user['id']]
            );
            Auth::refreshPasswordSignature($newHash);
            Logger::log('update_password', 'profile', (int) $user['id'], 'Mengubah password akun pribadi.');
            flash('success', 'Password berhasil diperbarui.');
            redirect(url('profile'));
        }
    }
}

$activePerms = RBAC::permissionsForRole((int) $user['role_id']);
$myUnits = $db->query('SELECT unit_code, building_name, floor, unit_type, status FROM units WHERE tenant_user_id = ? ORDER BY unit_code ASC', [(int) $user['id']]);

$pageTitle = 'Profil & Hak Akses Saya';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Profil Pengguna</h2>
        <p class="page-subtitle">Kelola informasi pribadi, keamanan akun, dan ringkasan hak akses RBAC Anda.</p>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <div><?= implode('<br>', array_map('e', $errors)) ?></div>
    </div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><h3>Informasi Akun</h3></div>
        <div class="card-body">
            <form method="post" action="<?= e(url('profile')) ?>">
                <?= CSRF::field() ?>
                <input type="hidden" name="action" value="profile">
                <div class="form-group">
                    <label class="form-label" for="profFullName">Nama Lengkap <span class="req">*</span></label>
                    <input type="text" id="profFullName" name="full_name" class="form-control" value="<?= e($oldProfile['full_name']) ?>" maxlength="120" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="profUsername">Username</label>
                    <input type="text" id="profUsername" class="form-control" value="<?= e($user['username']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label class="form-label" for="profEmail">Email</label>
                    <input type="email" id="profEmail" class="form-control" value="<?= e($user['email']) ?>" disabled>
                </div>
                <div class="form-group">
                    <label class="form-label" for="profPhone">Nomor Telepon / WhatsApp</label>
                    <input type="text" id="profPhone" name="phone" class="form-control" value="<?= e($oldProfile['phone']) ?>" maxlength="30">
                </div>
                <button type="submit" class="btn btn-primary">Simpan Profil</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>Ubah Password</h3></div>
        <div class="card-body">
            <form method="post" action="<?= e(url('profile')) ?>">
                <?= CSRF::field() ?>
                <input type="hidden" name="action" value="password">
                <div class="form-group">
                    <label class="form-label" for="profOldPass">Password Lama <span class="req">*</span></label>
                    <div class="password-wrap">
                        <input type="password" id="profOldPass" name="old_password" class="form-control" required>
                        <button type="button" class="password-toggle" data-password-toggle="profOldPass" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="profNewPass">Password Baru <span class="req">*</span></label>
                    <div class="password-wrap">
                        <input type="password" id="profNewPass" name="new_password" class="form-control" minlength="6" required>
                        <button type="button" class="password-toggle" data-password-toggle="profNewPass" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="profConfirmPass">Konfirmasi Password Baru <span class="req">*</span></label>
                    <div class="password-wrap">
                        <input type="password" id="profConfirmPass" name="confirm_password" class="form-control" minlength="6" required>
                        <button type="button" class="password-toggle" data-password-toggle="profConfirmPass" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="btn btn-navy">Perbarui Password</button>
            </form>
        </div>
    </div>
</div>

<?php if (!empty($myUnits)): ?>
<div class="card">
    <div class="card-header"><h3>Unit Properti Terhubung</h3></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr><th>Kode Unit</th><th>Gedung</th><th>Lantai</th><th>Tipe</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php foreach ($myUnits as $unit): ?>
                <tr>
                    <td><span class="ticket-code"><?= e($unit['unit_code']) ?></span></td>
                    <td><?= e($unit['building_name']) ?></td>
                    <td><?= e($unit['floor']) ?></td>
                    <td><?= e($unit['unit_type']) ?></td>
                    <td><?= unitStatusBadge((string) $unit['status']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>Izin RBAC Aktif (<?= count($activePerms) ?> Izin)</h3>
        <?= roleBadge((string) $user['role_slug'], (string) $user['role_name']) ?>
    </div>
    <div class="card-body">
        <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <?php foreach (array_keys($activePerms) as $slug): ?>
                <span class="badge badge-slate" style="font-family:monospace;"><?= e($slug) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
