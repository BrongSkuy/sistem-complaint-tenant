<?php
declare(strict_types=1);

RBAC::requirePermission('units.view');

$db = Database::getInstance();
$q = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(LOWER(u.unit_code) LIKE LOWER(?) OR LOWER(u.building_name) LIKE LOWER(?) OR LOWER(u.unit_type) LIKE LOWER(?) OR LOWER(COALESCE(t.full_name, \'\')) LIKE LOWER(?))';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'u.status = ?';
    $params[] = $status;
}
$whereSql = empty($where) ? '' : 'WHERE ' . implode(' AND ', $where);

$units = $db->query(
    "SELECT u.*, t.full_name AS tenant_name, t.phone AS tenant_phone,
            (SELECT COUNT(*) FROM complaints c WHERE c.unit_id = u.id) AS complaint_count
     FROM units u
     LEFT JOIN users t ON t.id = u.tenant_user_id
     {$whereSql}
     ORDER BY u.unit_code ASC",
    $params
);

$pageTitle = 'Data Unit Properti';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Manajemen Unit Properti</h2>
        <p class="page-subtitle">Daftar unit apartemen, ruang kantor, dan kios komersial beserta penghuni terhubung.</p>
    </div>
    <div class="page-actions">
        <?php if (can('units.create')): ?>
            <a class="btn btn-primary" href="<?= e(url('unit_form')) ?>">+ Tambah Unit</a>
        <?php endif; ?>
    </div>
</div>

<form class="filter-bar" method="get" action="index.php">
    <input type="hidden" name="page" value="units">
    <input type="text" name="q" class="form-control" placeholder="Cari kode unit, gedung, tipe, atau nama penghuni..." value="<?= e($q) ?>">
    <select name="status" class="form-control" aria-label="Filter status unit">
        <option value="">Semua Status</option>
        <option value="occupied" <?= $status === 'occupied' ? 'selected' : '' ?>>Terisi (Occupied)</option>
        <option value="vacant" <?= $status === 'vacant' ? 'selected' : '' ?>>Kosong (Vacant)</option>
        <option value="maintenance" <?= $status === 'maintenance' ? 'selected' : '' ?>>Perbaikan (Maintenance)</option>
    </select>
    <button type="submit" class="btn btn-navy btn-sm">Cari</button>
    <?php if ($q !== '' || $status !== ''): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('units')) ?>">Reset</a>
    <?php endif; ?>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kode Unit</th>
                    <th>Gedung &amp; Lantai</th>
                    <th>Tipe &amp; Luas</th>
                    <th>Penghuni (Tenant)</th>
                    <th>Status</th>
                    <th>Tiket</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($units)): ?>
                <tr><td colspan="7" class="text-muted" style="text-align:center;padding:30px;">Belum ada data unit properti.</td></tr>
            <?php else: ?>
                <?php foreach ($units as $u): ?>
                <tr>
                    <td><span class="ticket-code"><?= e($u['unit_code']) ?></span></td>
                    <td>
                        <span class="cell-title"><?= e($u['building_name']) ?></span>
                        <span class="cell-sub"><?= e($u['floor']) ?></span>
                    </td>
                    <td>
                        <span class="cell-title"><?= e($u['unit_type']) ?></span>
                        <span class="cell-sub"><?= number_format((float) $u['area_sqm'], 1) ?> m&sup2;</span>
                    </td>
                    <td>
                        <?php if ($u['tenant_name']): ?>
                            <span class="cell-title"><?= e($u['tenant_name']) ?></span>
                            <span class="cell-sub"><?= e($u['tenant_phone'] ?: '-') ?></span>
                        <?php else: ?>
                            <span class="text-muted">Belum ditempati</span>
                        <?php endif; ?>
                    </td>
                    <td><?= unitStatusBadge((string) $u['status']) ?></td>
                    <td><strong><?= (int) $u['complaint_count'] ?></strong></td>
                    <td class="text-right">
                        <div class="actions-cell" style="justify-content:flex-end;">
                            <?php if (can('units.edit')): ?>
                                <a class="btn btn-outline btn-xs" href="<?= e(url('unit_form', ['id' => $u['id']])) ?>">Edit</a>
                            <?php endif; ?>
                            <?php if (can('units.delete')): ?>
                                <form class="inline-form" method="post" action="<?= e(url('unit_delete')) ?>" data-confirm="Hapus unit properti <?= e($u['unit_code']) ?> secara permanen?">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-xs">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
