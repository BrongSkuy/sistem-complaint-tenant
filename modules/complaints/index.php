<?php
declare(strict_types=1);

RBAC::requireAnyPermission(['complaints.view_all', 'complaints.view_own']);

$db = Database::getInstance();
$user = Auth::user();
$canViewAll = can('complaints.view_all');

$q = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$priority = trim((string) ($_GET['priority'] ?? ''));
$categoryId = (int) ($_GET['category_id'] ?? 0);
$mine = (int) ($_GET['mine'] ?? 0);
$currentPage = max(1, (int) ($_GET['p'] ?? 1));
$perPage = (int) appConfig('per_page', 10);

$where = [];
$params = [];

if (!$canViewAll) {
    $where[] = '(c.tenant_id = ? OR c.assigned_to = ?)';
    $params[] = (int) $user['id'];
    $params[] = (int) $user['id'];
} elseif ($mine === 1) {
    $where[] = '(c.assigned_to = ? OR c.tenant_id = ?)';
    $params[] = (int) $user['id'];
    $params[] = (int) $user['id'];
}

if ($q !== '') {
    $where[] = '(LOWER(c.ticket_number) LIKE LOWER(?) OR LOWER(c.title) LIKE LOWER(?) OR LOWER(u.unit_code) LIKE LOWER(?) OR LOWER(t.full_name) LIKE LOWER(?))';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
}
if ($priority !== '') {
    $where[] = 'c.priority = ?';
    $params[] = $priority;
}
if ($categoryId > 0) {
    $where[] = 'c.category_id = ?';
    $params[] = $categoryId;
}

$whereSql = empty($where) ? '' : 'WHERE ' . implode(' AND ', $where);

[$cntRows, $categories] = $db->queryBatch([
    [
        'sql'    => "SELECT COUNT(*) AS cnt
                     FROM complaints c
                     INNER JOIN units u ON u.id = c.unit_id
                     INNER JOIN users t ON t.id = c.tenant_id
                     {$whereSql}",
        'params' => $params,
    ],
    [
        'sql'    => 'SELECT id, name FROM complaint_categories ORDER BY name ASC',
        'params' => [],
    ],
]);
$total = (int) ($cntRows[0]['cnt'] ?? 0);

$meta = paginateMeta($total, $currentPage, $perPage);
$listParams = array_merge($params, [$meta['per_page'], $meta['offset']]);

$complaints = $db->query(
    "SELECT c.*, u.unit_code, u.building_name, cat.name AS category_name,
            t.full_name AS tenant_name, tech.full_name AS tech_name
     FROM complaints c
     INNER JOIN units u ON u.id = c.unit_id
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users t ON t.id = c.tenant_id
     LEFT JOIN users tech ON tech.id = c.assigned_to
     {$whereSql}
     ORDER BY c.created_at DESC, c.id DESC
     LIMIT ? OFFSET ?",
    $listParams
);

$pageTitle = 'Tiket Complaint Tenant';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Daftar Tiket Complaint</h2>
        <p class="page-subtitle">Pantau, kelola, dan tindak lanjuti seluruh keluhan penghuni gedung.</p>
    </div>
    <div class="page-actions">
        <?php if (can('complaints.create')): ?>
            <a class="btn btn-primary" href="<?= e(url('complaint_create')) ?>">+ Buat Tiket Keluhan</a>
        <?php endif; ?>
    </div>
</div>

<form class="filter-bar" method="get" action="index.php">
    <input type="hidden" name="page" value="complaints">
    <input type="text" name="q" class="form-control" placeholder="Cari nomor tiket, judul, unit, pelapor..." value="<?= e($q) ?>">
    <select name="status" class="form-control" aria-label="Filter status">
        <option value="">Semua Status</option>
        <?php foreach (['open', 'assigned', 'in_progress', 'resolved', 'closed', 'rejected'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(complaintStatusLabel($st)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="priority" class="form-control" aria-label="Filter prioritas">
        <option value="">Semua Prioritas</option>
        <?php foreach (['urgent', 'high', 'medium', 'low'] as $pr): ?>
            <option value="<?= e($pr) ?>" <?= $priority === $pr ? 'selected' : '' ?>><?= e(priorityLabel($pr)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="category_id" class="form-control" aria-label="Filter kategori">
        <option value="0">Semua Kategori</option>
        <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>" <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if ($canViewAll && can('complaints.process')): ?>
        <label style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;white-space:nowrap;">
            <input type="checkbox" name="mine" value="1" <?= $mine === 1 ? 'checked' : '' ?>> Tugas Saya
        </label>
    <?php endif; ?>
    <button type="submit" class="btn btn-navy btn-sm">Filter</button>
    <?php if ($q !== '' || $status !== '' || $priority !== '' || $categoryId > 0 || $mine === 1): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('complaints')) ?>">Reset</a>
    <?php endif; ?>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Tiket &amp; Keluhan</th>
                    <th>Unit / Kategori</th>
                    <th>Teknisi</th>
                    <th>Prioritas</th>
                    <th>Status &amp; SLA</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($complaints)): ?>
                <tr><td colspan="6" class="text-muted" style="text-align:center;padding:34px;">Tidak ada data tiket complaint sesuai filter.</td></tr>
            <?php else: ?>
                <?php foreach ($complaints as $row): ?>
                <?php
                    $canEditRow = can('complaints.edit')
                        && !in_array($row['status'], ['closed', 'rejected'], true)
                        && ($canViewAll || ((int) $row['tenant_id'] === (int) $user['id'] && $row['status'] === 'open'));
                ?>
                <tr>
                    <td>
                        <a class="ticket-code" href="<?= e(url('complaint_detail', ['id' => $row['id']])) ?>"><?= e($row['ticket_number']) ?></a>
                        <span class="cell-title"><?= e($row['title']) ?></span>
                        <span class="cell-sub">Pelapor: <?= e($row['tenant_name']) ?> &middot; <?= e(formatDateTime((string) $row['created_at'])) ?></span>
                    </td>
                    <td>
                        <span class="cell-title"><?= e($row['unit_code']) ?></span>
                        <span class="cell-sub"><?= e($row['category_name']) ?></span>
                    </td>
                    <td>
                        <?= $row['tech_name'] ? '<span class="cell-title">' . e($row['tech_name']) . '</span>' : '<span class="text-muted">Belum ditugaskan</span>' ?>
                    </td>
                    <td><?= priorityBadge((string) $row['priority']) ?></td>
                    <td>
                        <div style="display:flex;flex-direction:column;gap:4px;align-items:flex-start;">
                            <?= complaintStatusBadge((string) $row['status']) ?>
                            <?= slaBadge($row['due_at'] ? (string) $row['due_at'] : null, (string) $row['status'], !empty($row['resolved_at']) ? (string) $row['resolved_at'] : null) ?>
                        </div>
                    </td>
                    <td class="text-right">
                        <div class="actions-cell" style="justify-content:flex-end;">
                            <a class="btn btn-outline btn-xs" href="<?= e(url('complaint_detail', ['id' => $row['id']])) ?>">Detail</a>
                            <?php if ($canEditRow): ?>
                                <a class="btn btn-outline btn-xs" href="<?= e(url('complaint_edit', ['id' => $row['id']])) ?>">Edit</a>
                            <?php endif; ?>
                            <?php if (can('complaints.delete')): ?>
                                <form class="inline-form" method="post" action="<?= e(url('complaint_delete')) ?>" data-confirm="Hapus permanen tiket <?= e($row['ticket_number']) ?> beserta riwayat dan fotonya?">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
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
    <?= renderPagination($meta, 'complaints', [
        'q' => $q, 'status' => $status, 'priority' => $priority, 'category_id' => $categoryId ?: null, 'mine' => $mine ?: null,
    ]) ?>
</div>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
