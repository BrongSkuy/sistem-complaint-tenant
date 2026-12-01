<?php
declare(strict_types=1);

RBAC::requirePermission('announcements.view');

$db = Database::getInstance();
$canManage = canAny(['announcements.create', 'announcements.edit', 'announcements.delete']);

$today = date('Y-m-d');
$whereSql = $canManage ? '' : 'WHERE a.is_published = 1 AND a.start_date <= ? AND a.end_date >= ?';
$whereParams = $canManage ? [] : [$today, $today];
$announcements = $db->query(
    "SELECT a.*, u.full_name AS creator_name
     FROM announcements a
     LEFT JOIN users u ON u.id = a.created_by
     {$whereSql}
     ORDER BY a.start_date DESC, a.id DESC",
    $whereParams
);

$pageTitle = 'Pengumuman Gedung';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Pengumuman &amp; Jadwal Pemeliharaan Gedung</h2>
        <p class="page-subtitle">Informasi resmi operasional gedung, jadwal maintenance, utilitas, dan keamanan bagi seluruh tenant.</p>
    </div>
    <div class="page-actions">
        <?php if (can('announcements.create')): ?>
            <a class="btn btn-primary" href="<?= e(url('announcement_form')) ?>">+ Buat Pengumuman</a>
        <?php endif; ?>
    </div>
</div>

<?php if (empty($announcements)): ?>
    <div class="card"><div class="card-body text-muted" style="text-align:center;padding:34px;">Belum ada pengumuman gedung.</div></div>
<?php else: ?>
    <div class="grid-2">
        <?php foreach ($announcements as $ann): ?>
        <div class="card mb-0">
            <div class="card-header">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <?= announcementCatBadge((string) $ann['category']) ?>
                    <?php if ((int) $ann['is_published'] !== 1): ?>
                        <span class="badge badge-slate">Draft</span>
                    <?php elseif ((string) $ann['end_date'] < $today): ?>
                        <span class="badge badge-slate">Berakhir</span>
                    <?php elseif ((string) $ann['start_date'] > $today): ?>
                        <span class="badge badge-indigo">Terjadwal</span>
                    <?php else: ?>
                        <span class="badge badge-teal">Tayang</span>
                    <?php endif; ?>
                </div>
                <span class="cell-sub" style="white-space:nowrap;"><?= e(formatDate((string) $ann['start_date'])) ?> &ndash; <?= e(formatDate((string) $ann['end_date'])) ?></span>
            </div>
            <div class="card-body">
                <h3 style="margin:0 0 8px;font-size:16px;"><?= e($ann['title']) ?></h3>
                <p class="prose-wrap" style="margin:0 0 14px;color:var(--navy-700);white-space:pre-line;"><?= e($ann['content']) ?></p>
                <div style="display:flex;justify-content:space-between;align-items:center;padding-top:12px;border-top:1px solid var(--slate-100);gap:10px;flex-wrap:wrap;">
                    <span class="cell-sub">Oleh: <?= e($ann['creator_name'] ?? 'Admin') ?> &middot; <?= e(formatDateTime((string) $ann['created_at'])) ?></span>
                    <div class="actions-cell">
                        <?php if (can('announcements.edit')): ?>
                            <a class="btn btn-outline btn-xs" href="<?= e(url('announcement_form', ['id' => $ann['id']])) ?>">Edit</a>
                        <?php endif; ?>
                        <?php if (can('announcements.delete')): ?>
                            <form class="inline-form" method="post" action="<?= e(url('announcement_delete')) ?>" data-confirm="Hapus pengumuman gedung ini secara permanen?">
                                <?= CSRF::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $ann['id'] ?>">
                                <button type="submit" class="btn btn-danger-outline btn-xs">Hapus</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
