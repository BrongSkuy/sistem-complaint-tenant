<?php
declare(strict_types=1);

RBAC::requirePermission('users.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('users'));
}
CSRF::requireValid();

$id = (int) ($_POST['id'] ?? 0);
$currentUser = Auth::user();
if ($id === (int) $currentUser['id']) {
    flash('error', 'Anda tidak dapat menghapus akun yang sedang digunakan.');
    redirect(url('users'));
}

$db = Database::getInstance();
$usr = $db->fetchOne('SELECT u.id, u.full_name, u.email, r.slug AS role_slug FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$id]);
if (!$usr) {
    flash('error', 'Pengguna tidak ditemukan.');
    redirect(url('users'));
}

if (($currentUser['role_slug'] ?? '') !== 'super_admin' && ($usr['role_slug'] ?? '') === 'super_admin') {
    Logger::log('access_denied', 'users', $id, "Upaya hapus akun Super Admin oleh {$currentUser['full_name']}.");
    flash('error', 'Anda tidak berwenang menghapus akun Super Admin.');
    redirect(url('users'));
}

$complaintCnt = (int) $db->fetchColumn('SELECT COUNT(*) FROM complaints WHERE tenant_id = ?', [$id]);
if ($complaintCnt > 0) {
    flash('error', "Pengguna {$usr['full_name']} masih memiliki {$complaintCnt} tiket complaint. Nonaktifkan akunnya melalui Edit jika tidak digunakan lagi.");
    redirect(url('users'));
}

$db->executeBatch([
    ['sql' => "UPDATE units SET tenant_user_id = NULL, status = CASE WHEN status = 'occupied' THEN 'vacant' ELSE status END WHERE tenant_user_id = ?", 'params' => [$id]],
    ['sql' => "UPDATE complaints SET assigned_to = NULL, status = CASE WHEN status IN ('assigned', 'in_progress') THEN 'open' ELSE status END WHERE assigned_to = ?", 'params' => [$id]],
    ['sql' => 'DELETE FROM users WHERE id = ?', 'params' => [$id]],
]);

Logger::log('delete', 'users', $id, "Menghapus pengguna {$usr['full_name']} ({$usr['email']}).");
flash('success', "Pengguna {$usr['full_name']} berhasil dihapus.");
redirect(url('users'));
