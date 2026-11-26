<?php
declare(strict_types=1);

RBAC::requirePermission('roles.view');

$db = Database::getInstance();
[$permCntRows, $roles] = $db->queryBatch([
    ['sql' => 'SELECT COUNT(*) AS cnt FROM permissions', 'params' => []],
    [
        'sql'    => 'SELECT r.*,
                            (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count,
                            (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perm_count
                     FROM roles r
                     ORDER BY r.id ASC',
        'params' => [],
    ],
]);
$totalPerms = (int) ($permCntRows[0]['cnt'] ?? 0);

$pageTitle = 'Role & Pengelolaan RBAC';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Manajemen Role &amp; Pengelolaan RBAC</h2>
        <p class="page-subtitle">Atur peran pengguna dan konfigurasikan matriks hak akses (Role-Based Access Control) secara dinamis.</p>
    </div>
    <div class="page-actions">
        <?php if (can('roles.create')): ?>
            <a class="btn btn-primary" href="<?= e(url('role_form')) ?>">+ Tambah Role Kustom</a>
        <?php endif; ?>
    </div>
</div>

<div class="alert alert-info">
    <span><strong>RBAC Real-Time Berbasis Database:</strong> Perubahan centang izin pada tombol <em>Kelola Izin RBAC</em> langsung mengubah akses menu sidebar, tombol aksi, dan proteksi HTTP 403 untuk semua akun pada role terkait tanpa perlu ubah kode.</span>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Nama Role &amp; Slug</th>
                    <th>Deskripsi</th>
                    <th>Tipe</th>
                    <th>Jumlah User</th>
                    <th>Hak Akses Aktif</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($roles as $r): ?>
                <tr>
                    <td>
                        <div style="margin-bottom:3px;"><?= roleBadge((string) $r['slug'], (string) $r['name']) ?></div>
                        <span class="cell-sub" style="font-family:monospace;"><?= e($r['slug']) ?></span>
                    </td>
                    <td><span class="cell-sub" style="color:var(--navy-700);"><?= e($r['description'] ?: '-') ?></span></td>
                    <td>
                        <?= (int) $r['is_system'] === 1 ? '<span class="badge badge-slate">Sistem Bawaan</span>' : '<span class="badge badge-blue">Role Kustom</span>' ?>
                    </td>
                    <td><strong><?= (int) $r['user_count'] ?></strong> akun</td>
                    <td>
                        <span class="badge badge-teal"><?= (int) $r['perm_count'] ?> / <?= $totalPerms ?> izin</span>
                    </td>
                    <td class="text-right">
                        <div class="actions-cell" style="justify-content:flex-end;">
                            <?php if (can('roles.manage_permissions')): ?>
                                <a class="btn btn-primary btn-xs" href="<?= e(url('role_permissions', ['id' => $r['id']])) ?>">Kelola Izin RBAC</a>
                            <?php endif; ?>
                            <?php if (can('roles.edit')): ?>
                                <a class="btn btn-outline btn-xs" href="<?= e(url('role_form', ['id' => $r['id']])) ?>">Edit</a>
                            <?php endif; ?>
                            <?php if (can('roles.delete') && (int) $r['is_system'] === 0): ?>
                                <form class="inline-form" method="post" action="<?= e(url('role_delete')) ?>" data-confirm="Hapus role kustom <?= e($r['name']) ?> beserta konfigurasi izinnya?">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-xs">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
