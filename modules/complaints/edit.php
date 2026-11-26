<?php
declare(strict_types=1);

RBAC::requirePermission('complaints.edit');

$db = Database::getInstance();
$user = Auth::user();
$canViewAll = can('complaints.view_all');
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$complaint = $db->fetchOne('SELECT * FROM complaints WHERE id = ?', [$id]);
if (!$complaint) {
    flash('error', 'Tiket complaint tidak ditemukan.');
    redirect(url('complaints'));
}

$isOwner = (int) $complaint['tenant_id'] === (int) $user['id'];
if (!$canViewAll && (!$isOwner || $complaint['status'] !== 'open')) {
    flash('error', 'Anda hanya dapat mengedit tiket milik sendiri saat status masih Open.');
    redirect(url('complaint_detail', ['id' => $id]));
}

$units = $canViewAll
    ? $db->query('SELECT id, unit_code, building_name, floor FROM units ORDER BY unit_code ASC')
    : $db->query('SELECT id, unit_code, building_name, floor FROM units WHERE tenant_user_id = ? OR id = ? ORDER BY unit_code ASC', [(int) $user['id'], (int) $complaint['unit_id']]);
$categories = $db->query('SELECT * FROM complaint_categories WHERE is_active = 1 OR id = ? ORDER BY name ASC', [(int) $complaint['category_id']]);

$errors = [];
$old = [
    'unit_id'     => (int) $complaint['unit_id'],
    'category_id' => (int) $complaint['category_id'],
    'priority'    => (string) $complaint['priority'],
    'title'       => (string) $complaint['title'],
    'description' => (string) $complaint['description'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['unit_id']     = (int) ($_POST['unit_id'] ?? 0);
    $old['category_id'] = (int) ($_POST['category_id'] ?? 0);
    $old['priority']    = (string) ($_POST['priority'] ?? 'medium');
    $old['title']       = trim((string) ($_POST['title'] ?? ''));
    $old['description'] = trim((string) ($_POST['description'] ?? ''));

    if ($old['unit_id'] <= 0) $errors[] = 'Unit wajib dipilih.';
    if ($old['category_id'] <= 0) $errors[] = 'Kategori wajib dipilih.';
    if (!in_array($old['priority'], ['low', 'medium', 'high', 'urgent'], true)) $errors[] = 'Prioritas tidak valid.';
    if (mb_strlen($old['title']) < 5) $errors[] = 'Judul minimal 5 karakter.';
    if (mb_strlen($old['description']) < 10) $errors[] = 'Deskripsi minimal 10 karakter.';

    // Proteksi IDOR: Tenant tidak boleh memindahkan tiket ke unit milik tenant lain
    if (empty($errors) && !$canViewAll) {
        $targetUnit = $db->fetchOne('SELECT id, unit_code, tenant_user_id FROM units WHERE id = ?', [$old['unit_id']]);
        if (!$targetUnit || ((int) ($targetUnit['tenant_user_id'] ?? 0) !== (int) $user['id'] && (int) $targetUnit['id'] !== (int) $complaint['unit_id'])) {
            Logger::log('access_denied', 'complaints', $id, "Upaya IDOR edit unit_id={$old['unit_id']} pada tiket #{$id} oleh {$user['full_name']}.");
            http_response_code(403);
            $requiredPermission = 'complaints.view_all';
            require dirname(__DIR__, 2) . '/views/layouts/403.php';
            exit;
        }
    }

    if (empty($errors)) {
        $photoBeforeId = $complaint['photo_before_id'] ? (int) $complaint['photo_before_id'] : null;
        if (isset($_FILES['photo_before']) && ($_FILES['photo_before']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveComplaintMedia($_FILES['photo_before'], $id, 'before', (int) $user['id']);
            if (!$up['ok']) {
                $errors[] = $up['error'];
            } else {
                $photoBeforeId = (int) $up['id'];
            }
        }
    }

    if (empty($errors)) {
        $catRow = $db->fetchOne('SELECT sla_resolve_hours FROM complaint_categories WHERE id = ?', [$old['category_id']]);
        $slaHours = (int) ($catRow['sla_resolve_hours'] ?? 24);
        $dueAt = date('Y-m-d H:i:s', strtotime((string) $complaint['created_at'] . " +{$slaHours} hours"));
        $ts = now();

        $db->execute(
            'UPDATE complaints SET unit_id = ?, category_id = ?, priority = ?, title = ?, description = ?, photo_before_id = ?, due_at = ?, updated_at = ? WHERE id = ?',
            [$old['unit_id'], $old['category_id'], $old['priority'], $old['title'], $old['description'], $photoBeforeId, $dueAt, $ts, $id]
        );
        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, (int) $user['id'], 'edited', $complaint['status'], $complaint['status'], 'Data informasi tiket keluhan diperbarui.', $ts]
        );
        Logger::log('update', 'complaints', $id, "Mengubah data tiket {$complaint['ticket_number']}.");
        flash('success', 'Tiket keluhan berhasil diperbarui.');
        redirect(url('complaint_detail', ['id' => $id]));
    }
}

$pageTitle = 'Edit Tiket ' . $complaint['ticket_number'];
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Edit Tiket <span class="ticket-code"><?= e($complaint['ticket_number']) ?></span></h2>
        <p class="page-subtitle">Perbarui rincian keluhan atau lampiran foto bukti.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('complaint_detail', ['id' => $id])) ?>">&larr; Kembali ke Detail</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Ubah Data Complaint</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('complaint_edit', ['id' => $id])) ?>" enctype="multipart/form-data">
            <?= CSRF::field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">Unit Properti <span class="req">*</span></label>
                    <select name="unit_id" class="form-control" required>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= $old['unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['unit_code']) ?> — <?= e($u['building_name']) ?> (<?= e($u['floor']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Kategori Keluhan <span class="req">*</span></label>
                    <select name="category_id" class="form-control" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $old['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                [<?= e($cat['code']) ?>] <?= e($cat['name']) ?> (SLA: <?= (int) $cat['sla_resolve_hours'] ?> jam)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Prioritas <span class="req">*</span></label>
                    <select name="priority" class="form-control" required>
                        <?php foreach (['low', 'medium', 'high', 'urgent'] as $pr): ?>
                            <option value="<?= e($pr) ?>" <?= $old['priority'] === $pr ? 'selected' : '' ?>><?= e(priorityLabel($pr)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="photoEditInput">Ganti Foto Bukti Awal (Opsional)</label>
                    <label class="file-dropzone" for="photoEditInput">
                        <span class="file-dropzone-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        </span>
                        <span class="file-dropzone-text">
                            <span class="file-dropzone-title">Pilih foto baru (kosongkan jika tetap)</span>
                            <span class="file-dropzone-sub">Format JPG, PNG, WEBP &middot; Maksimal 2 MB</span>
                        </span>
                        <img class="file-dropzone-preview" src="" alt="Pratinjau foto">
                        <input type="file" id="photoEditInput" name="photo_before" accept="image/jpeg,image/png,image/webp">
                    </label>
                </div>

                <div class="form-group full-span">
                    <label class="form-label">Judul Keluhan <span class="req">*</span></label>
                    <input type="text" name="title" class="form-control" value="<?= e($old['title']) ?>" maxlength="160" required>
                </div>

                <div class="form-group full-span">
                    <label class="form-label">Deskripsi Detail <span class="req">*</span></label>
                    <textarea name="description" class="form-control" rows="5" required><?= e($old['description']) ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                <a class="btn btn-outline" href="<?= e(url('complaint_detail', ['id' => $id])) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
