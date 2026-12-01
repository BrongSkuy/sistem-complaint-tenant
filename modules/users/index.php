<?php
declare(strict_types=1);

RBAC::requirePermission('users.view');

$db = Database::getInstance();
$currentUser = Auth::user();
$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = (int) ($_GET['role_id'] ?? 0);

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(LOWER(u.full_name) LIKE LOWER(?) OR LOWER(u.username) LIKE LOWER(?) OR LOWER(u.email) LIKE LOWER(?))';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($roleFilter > 0) {
    $where[] = 'u.role_id = ?';
    $params[] = $roleFilter;
}
$whereSql = empty($where) ? '' : 'WHERE ' . implode(' AND ', $where);

[$users, $roles] = $db->queryBatch([
    [
        'sql'    => "SELECT u.*, r.name AS role_name, r.slug AS role_slug
                     FROM users u
                     INNER JOIN roles r ON r.id = u.role_id
                     {$whereSql}
                     ORDER BY u.role_id ASC, u.full_name ASC",
        'params' => $params,
    ],
    [
        'sql'    => 'SELECT id, name FROM roles ORDER BY id ASC',
        'params' => [],
    ],
]);

$pageTitle = 'Manajemen Pengguna';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Manajemen Pengguna (Users)</h2>
        <p class="page-subtitle">Kelola akun Super Admin, Building Manager, Teknisi, Tenant, serta penetapan role masing-masing.</p>
    </div>
    <div class="page-actions">
        <?php if (can('users.create')): ?>
            <a class="btn btn-primary" href="<?= e(url('user_form')) ?>">+ Tambah Pengguna</a>
        <?php endif; ?>
    </div>
</div>

<form class="filter-bar" method="get" action="index.php">
    <input type="hidden" name="page" value="users">
    <input type="text" name="q" class="form-control" placeholder="Cari nama, username, atau email..." value="<?= e($q) ?>">
    <select name="role_id" class="form-control" aria-label="Filter role pengguna">
        <option value="0">Semua Role</option>
        <?php foreach ($roles as $r): ?>
            <option value="<?= (int) $r['id'] ?>" <?= $roleFilter === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-navy btn-sm">Filter</button>
    <?php if ($q !== '' || $roleFilter > 0): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('users')) ?>">Reset</a>
    <?php endif; ?>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Pengguna</th>
                    <th>Kontak</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Login Terakhir</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($users)): ?>
                <tr><td colspan="6" class="text-muted" style="text-align:center;padding:30px;">Tidak ada pengguna ditemukan.</td></tr>
            <?php else: ?>
                <?php foreach ($users as $usr): ?>
                <tr>
                    <td>
                        <span class="cell-title"><?= e($usr['full_name']) ?></span>
                        <span class="cell-sub">@<?= e($usr['username']) ?></span>
                    </td>
                    <td>
                        <span class="cell-title"><?= e($usr['email']) ?></span>
                        <span class="cell-sub"><?= e($usr['phone'] ?: '-') ?></span>
                    </td>
                    <td><?= roleBadge((string) $usr['role_slug'], (string) $usr['role_name']) ?></td>
                    <td>
                        <?= (int) $usr['is_active'] === 1 ? '<span class="badge badge-teal">Aktif</span>' : '<span class="badge badge-red">Nonaktif</span>' ?>
                    </td>
                    <td><span class="cell-sub" style="white-space:nowrap;"><?= e(formatDateTime($usr['last_login_at'] ? (string) $usr['last_login_at'] : null)) ?></span></td>
                    <td class="text-right">
                        <div class="actions-cell" style="justify-content:flex-end;">
                            <?php if (can('users.edit')): ?>
                                <a class="btn btn-outline btn-xs" href="<?= e(url('user_form', ['id' => $usr['id']])) ?>">Edit</a>
                            <?php endif; ?>
                            <?php if (can('users.delete') && (int) $usr['id'] !== (int) $currentUser['id']): ?>
                                <form class="inline-form" method="post" action="<?= e(url('user_delete')) ?>" data-confirm="Hapus akun pengguna <?= e($usr['full_name']) ?> secara permanen?">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $usr['id'] ?>">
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
