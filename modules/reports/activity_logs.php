<?php
declare(strict_types=1);

RBAC::requirePermission('activity_logs.view');

$db = Database::getInstance();
$moduleFilter = trim((string) ($_GET['module'] ?? ''));
$currentPage = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 15;

$where = [];
$params = [];
if ($moduleFilter !== '') {
    $where[] = 'a.module = ?';
    $params[] = $moduleFilter;
}
$whereSql = empty($where) ? '' : 'WHERE ' . implode(' AND ', $where);

$total = (int) $db->fetchColumn("SELECT COUNT(*) FROM activity_logs a {$whereSql}", $params);
$meta = paginateMeta($total, $currentPage, $perPage);

$logs = $db->query(
    "SELECT a.*, u.full_name AS actor_name, r.name AS actor_role
     FROM activity_logs a
     LEFT JOIN users u ON u.id = a.user_id
     LEFT JOIN roles r ON r.id = u.role_id
     {$whereSql}
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT ? OFFSET ?",
    array_merge($params, [$meta['per_page'], $meta['offset']])
);

$modules = $db->query('SELECT DISTINCT module FROM activity_logs ORDER BY module ASC');

$pageTitle = 'Audit Trail Aktivitas';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Audit Trail &amp; Log Keamanan RBAC</h2>
        <p class="page-subtitle">Rekam jejak seluruh aktivitas login, operasi CRUD, perubahan matriks RBAC, dan penolakan akses 403.</p>
    </div>
</div>

<form class="filter-bar" method="get" action="index.php">
    <input type="hidden" name="page" value="activity_logs">
    <select name="module" class="form-control" aria-label="Filter modul audit">
        <option value="">Semua Modul</option>
        <?php foreach ($modules as $m): ?>
            <option value="<?= e($m['module']) ?>" <?= $moduleFilter === (string) $m['module'] ? 'selected' : '' ?>><?= e(strtoupper((string) $m['module'])) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-navy btn-sm">Filter</button>
    <?php if ($moduleFilter !== ''): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('activity_logs')) ?>">Reset</a>
    <?php endif; ?>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Modul &amp; Aksi</th>
                    <th>Keterangan</th>
                    <th>IP Address</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($logs)): ?>
                <tr><td colspan="5" class="text-muted" style="text-align:center;padding:30px;">Belum ada catatan aktivitas.</td></tr>
            <?php else: ?>
                <?php foreach ($logs as $lg): ?>
                <?php
                    $actCls = 'badge-slate';
                    if (in_array($lg['action'], ['access_denied', 'login_failed', 'delete', 'reject'], true)) $actCls = 'badge-red';
                    elseif (in_array($lg['action'], ['create', 'login'], true)) $actCls = 'badge-teal';
                    elseif (in_array($lg['action'], ['rbac_update', 'assign'], true)) $actCls = 'badge-indigo';
                    elseif ($lg['action'] === 'update') $actCls = 'badge-blue';
                ?>
                <tr>
                    <td><span class="cell-sub" style="white-space:nowrap;"><?= e(formatDateTime((string) $lg['created_at'])) ?></span></td>
                    <td>
                        <span class="cell-title"><?= e($lg['actor_name'] ?? 'Guest / Sistem') ?></span>
                        <span class="cell-sub"><?= e($lg['actor_role'] ?? '-') ?></span>
                    </td>
                    <td>
                        <span class="badge <?= $actCls ?>"><?= e($lg['action']) ?></span>
                        <span class="cell-sub" style="font-family:monospace;"><?= e($lg['module']) ?></span>
                    </td>
                    <td><?= e($lg['description']) ?></td>
                    <td><span class="cell-sub" style="font-family:monospace;"><?= e($lg['ip_address'] ?? '-') ?></span></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= renderPagination($meta, 'activity_logs', array_filter(['module' => $moduleFilter])) ?>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
