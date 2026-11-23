<?php
declare(strict_types=1);

RBAC::requirePermission('units.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('units'));
}
CSRF::requireValid();

$id = (int) ($_POST['id'] ?? 0);
$db = Database::getInstance();
$unit = $db->fetchOne('SELECT id, unit_code FROM units WHERE id = ?', [$id]);

if (!$unit) {
    flash('error', 'Unit properti tidak ditemukan.');
    redirect(url('units'));
}

$usedCount = (int) $db->fetchColumn('SELECT COUNT(*) FROM complaints WHERE unit_id = ?', [$id]);
if ($usedCount > 0) {
    flash('error', "Unit {$unit['unit_code']} tidak dapat dihapus karena masih memiliki {$usedCount} riwayat tiket complaint.");
    redirect(url('units'));
}

$db->execute('DELETE FROM units WHERE id = ?', [$id]);
Logger::log('delete', 'units', $id, "Menghapus unit properti {$unit['unit_code']}.");
flash('success', "Unit {$unit['unit_code']} berhasil dihapus.");
redirect(url('units'));
