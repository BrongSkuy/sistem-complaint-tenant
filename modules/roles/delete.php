<?php
declare(strict_types=1);

RBAC::requirePermission('roles.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('roles'));
}
CSRF::requireValid();

$id = (int) ($_POST['id'] ?? 0);
$db = Database::getInstance();
$role = $db->fetchOne('SELECT * FROM roles WHERE id = ?', [$id]);

if (!$role) {
    flash('error', 'Role tidak ditemukan.');
    redirect(url('roles'));
}
if ((int) $role['is_system'] === 1) {
    flash('error', 'Role sistem bawaan tidak dapat dihapus.');
    redirect(url('roles'));
}

$userCount = (int) $db->fetchColumn('SELECT COUNT(*) FROM users WHERE role_id = ?', [$id]);
if ($userCount > 0) {
    flash('error', "Role {$role['name']} tidak dapat dihapus karena masih digunakan oleh {$userCount} akun pengguna.");
    redirect(url('roles'));
}

$db->executeBatch([
    ['sql' => 'DELETE FROM role_permissions WHERE role_id = ?', 'params' => [$id]],
    ['sql' => 'DELETE FROM roles WHERE id = ?', 'params' => [$id]],
]);

Logger::log('delete', 'roles', $id, "Menghapus role kustom {$role['name']} ({$role['slug']}).");
flash('success', "Role {$role['name']} berhasil dihapus.");
redirect(url('roles'));
