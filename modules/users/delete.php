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
$usr = $db->fetchOne('SELECT id, full_name, email FROM users WHERE id = ?', [$id]);
if (!$usr) {
    flash('error', 'Pengguna tidak ditemukan.');
    redirect(url('users'));
}

$complaintCnt = (int) $db->fetchColumn('SELECT COUNT(*) FROM complaints WHERE tenant_id = ?', [$id]);
if ($complaintCnt > 0) {
    flash('error', "Pengguna {$usr['full_name']} masih memiliki {$complaintCnt} tiket complaint. Nonaktifkan akunnya melalui Edit jika tidak digunakan lagi.");
    redirect(url('users'));
}

$db->executeBatch([
    ['sql' => 'UPDATE units SET tenant_user_id = NULL WHERE tenant_user_id = ?', 'params' => [$id]],
    ['sql' => 'UPDATE complaints SET assigned_to = NULL WHERE assigned_to = ?', 'params' => [$id]],
    ['sql' => 'DELETE FROM users WHERE id = ?', 'params' => [$id]],
]);

Logger::log('delete', 'users', $id, "Menghapus pengguna {$usr['full_name']} ({$usr['email']}).");
flash('success', "Pengguna {$usr['full_name']} berhasil dihapus.");
redirect(url('users'));
