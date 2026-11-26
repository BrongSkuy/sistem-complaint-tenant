<?php
declare(strict_types=1);

RBAC::requirePermission('categories.view');

$db = Database::getInstance();
$categories = $db->query(
    'SELECT cat.*, (SELECT COUNT(*) FROM complaints c WHERE c.category_id = cat.id) AS ticket_count
     FROM complaint_categories cat
     ORDER BY cat.code ASC'
);

$pageTitle = 'Kategori Keluhan & SLA';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Master Kategori Keluhan &amp; Standar SLA</h2>
        <p class="page-subtitle">Atur klasifikasi jenis gangguan gedung beserta target waktu respons dan penyelesaian.</p>
    </div>
    <div class="page-actions">
        <?php if (can('categories.create')): ?>
            <a class="btn btn-primary" href="<?= e(url('category_form')) ?>">+ Tambah Kategori</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Kategori &amp; Deskripsi</th>
                    <th>SLA Respons</th>
                    <th>SLA Penyelesaian</th>
                    <th>Total Tiket</th>
                    <th>Status</th>
                    <th class="text-right">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($categories)): ?>
                <tr><td colspan="7" class="text-muted" style="text-align:center;padding:30px;">Belum ada data kategori.</td></tr>
            <?php else: ?>
                <?php foreach ($categories as $cat): ?>
                <tr>
                    <td><span class="ticket-code"><?= e($cat['code']) ?></span></td>
                    <td>
                        <span class="cell-title"><?= e($cat['name']) ?></span>
                        <span class="cell-sub"><?= e($cat['description'] ?: '-') ?></span>
                    </td>
                    <td><strong><?= (int) $cat['sla_response_hours'] ?></strong> jam</td>
                    <td><strong><?= (int) $cat['sla_resolve_hours'] ?></strong> jam</td>
                    <td><?= (int) $cat['ticket_count'] ?></td>
                    <td>
                        <?= (int) $cat['is_active'] === 1 ? '<span class="badge badge-teal">Aktif</span>' : '<span class="badge badge-slate">Nonaktif</span>' ?>
                    </td>
                    <td class="text-right">
                        <div class="actions-cell" style="justify-content:flex-end;">
                            <?php if (can('categories.edit')): ?>
                                <a class="btn btn-outline btn-xs" href="<?= e(url('category_form', ['id' => $cat['id']])) ?>">Edit</a>
                            <?php endif; ?>
                            <?php if (can('categories.delete')): ?>
                                <form class="inline-form" method="post" action="<?= e(url('category_delete')) ?>" data-confirm="Hapus kategori keluhan <?= e($cat['name']) ?> secara permanen?">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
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
