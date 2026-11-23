<?php
declare(strict_types=1);

RBAC::requirePermission('announcements.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('announcements'));
}
CSRF::requireValid();

$id = (int) ($_POST['id'] ?? 0);
$db = Database::getInstance();
$ann = $db->fetchOne('SELECT id, title FROM announcements WHERE id = ?', [$id]);
if (!$ann) {
    flash('error', 'Pengumuman tidak ditemukan.');
    redirect(url('announcements'));
}

$db->execute('DELETE FROM announcements WHERE id = ?', [$id]);
Logger::log('delete', 'announcements', $id, "Menghapus pengumuman: {$ann['title']}.");
flash('success', 'Pengumuman berhasil dihapus.');
redirect(url('announcements'));
