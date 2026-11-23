<?php
declare(strict_types=1);

RBAC::requirePermission('categories.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(url('categories'));
}
CSRF::requireValid();

$id = (int) ($_POST['id'] ?? 0);
$db = Database::getInstance();
$cat = $db->fetchOne('SELECT id, code, name FROM complaint_categories WHERE id = ?', [$id]);

if (!$cat) {
    flash('error', 'Kategori tidak ditemukan.');
    redirect(url('categories'));
}

$used = (int) $db->fetchColumn('SELECT COUNT(*) FROM complaints WHERE category_id = ?', [$id]);
if ($used > 0) {
    flash('error', "Kategori {$cat['name']} tidak dapat dihapus karena masih digunakan oleh {$used} tiket complaint.");
    redirect(url('categories'));
}

$db->execute('DELETE FROM complaint_categories WHERE id = ?', [$id]);
Logger::log('delete', 'categories', $id, "Menghapus kategori [{$cat['code']}] {$cat['name']}.");
flash('success', "Kategori {$cat['name']} berhasil dihapus.");
redirect(url('categories'));
