<?php
declare(strict_types=1);

RBAC::requirePermission('complaints.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('complaints'));
}
CSRF::requireValid();

$id = (int) ($_POST['id'] ?? 0);
$db = Database::getInstance();
$complaint = $db->fetchOne('SELECT id, ticket_number, title FROM complaints WHERE id = ?', [$id]);

if (!$complaint) {
    flash('error', 'Tiket complaint tidak ditemukan.');
    redirect(url('complaints'));
}

$db->executeBatch([
    ['sql' => 'DELETE FROM complaint_logs WHERE complaint_id = ?', 'params' => [$id]],
    ['sql' => 'DELETE FROM complaint_media WHERE complaint_id = ?', 'params' => [$id]],
    ['sql' => 'DELETE FROM complaints WHERE id = ?', 'params' => [$id]],
]);

Logger::log('delete', 'complaints', $id, "Menghapus tiket {$complaint['ticket_number']} ({$complaint['title']}).");
flash('success', "Tiket {$complaint['ticket_number']} berhasil dihapus.");
redirect(url('complaints'));
