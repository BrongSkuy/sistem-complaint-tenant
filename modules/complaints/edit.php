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
if (in_array($complaint['status'], ['closed', 'rejected'], true)) {
    flash('error', 'Tiket yang sudah ditutup atau ditolak tidak dapat diedit.');
    redirect(url('complaint_detail', ['id' => $id]));
}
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
    if (mb_strlen($old['title']) > 160) $errors[] = 'Judul maksimal 160 karakter.';
    if (mb_strlen($old['description']) < 10) $errors[] = 'Deskripsi minimal 10 karakter.';

    $targetUnit = $old['unit_id'] > 0
        ? $db->fetchOne('SELECT id, unit_code, tenant_user_id FROM units WHERE id = ?', [$old['unit_id']])
        : null;
    $catRow = $old['category_id'] > 0
        ? $db->fetchOne('SELECT id, sla_resolve_hours FROM complaint_categories WHERE id = ? AND (is_active = 1 OR id = ?)', [$old['category_id'], (int) $complaint['category_id']])
        : null;

    if ($old['unit_id'] > 0 && !$targetUnit) $errors[] = 'Unit properti tidak ditemukan.';
    if ($old['category_id'] > 0 && !$catRow) $errors[] = 'Kategori keluhan tidak valid.';

    // Proteksi IDOR: Tenant tidak boleh memindahkan tiket ke unit milik tenant lain
    if ($targetUnit && !$canViewAll) {
        if ((int) ($targetUnit['tenant_user_id'] ?? 0) !== (int) $user['id'] && (int) $targetUnit['id'] !== (int) $complaint['unit_id']) {
            Logger::log('access_denied', 'complaints', $id, "Upaya IDOR edit unit_id={$old['unit_id']} pada tiket #{$id} oleh {$user['full_name']}.");
            http_response_code(403);
            $requiredPermission = 'complaints.view_all';
            require dirname(__DIR__, 2) . '/views/layouts/403.php';
            exit;
        }
    }

    $oldMediaToDelete = null;
    if (empty($errors)) {
        $photoBeforeId = $complaint['photo_before_id'] ? (int) $complaint['photo_before_id'] : null;
        if (isset($_FILES['photo_before']) && ($_FILES['photo_before']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveComplaintMedia($_FILES['photo_before'], $id, 'before', (int) $user['id']);
            if (!$up['ok']) {
                $errors[] = $up['error'];
            } else {
                $oldMediaToDelete = $photoBeforeId;
                $photoBeforeId = (int) $up['id'];
            }
        }
    }

    if (empty($errors)) {
        $slaHours = (int) ($catRow['sla_resolve_hours'] ?? 24);
        $dueAt = date('Y-m-d H:i:s', strtotime((string) $complaint['created_at'] . " +{$slaHours} hours"));
        $ts = now();
        $newTenantId = (int) $complaint['tenant_id'];
        if ($canViewAll && (int) $old['unit_id'] !== (int) $complaint['unit_id'] && !empty($targetUnit['tenant_user_id'])) {
            $newTenantId = (int) $targetUnit['tenant_user_id'];
        }

        $db->execute(
            'UPDATE complaints SET tenant_id = ?, unit_id = ?, category_id = ?, priority = ?, title = ?, description = ?, photo_before_id = ?, due_at = ?, updated_at = ? WHERE id = ?',
            [$newTenantId, $old['unit_id'], $old['category_id'], $old['priority'], $old['title'], $old['description'], $photoBeforeId, $dueAt, $ts, $id]
        );
        if ($oldMediaToDelete !== null && $oldMediaToDelete !== $photoBeforeId) {
            $db->execute('DELETE FROM complaint_media WHERE id = ? AND complaint_id = ?', [$oldMediaToDelete, $id]);
        }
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
    <div class="alert alert-error" role="alert"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Ubah Data Complaint</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('complaint_edit', ['id' => $id])) ?>" enctype="multipart/form-data">
            <?= CSRF::field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="editUnitId">Unit Properti <span class="req">*</span></label>
                    <select id="editUnitId" name="unit_id" class="form-control" required>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= $old['unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['unit_code']) ?> — <?= e($u['building_name']) ?> (<?= e($u['floor']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="editCatId">Kategori Keluhan <span class="req">*</span></label>
                    <select id="editCatId" name="category_id" class="form-control" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $old['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                [<?= e($cat['code']) ?>] <?= e($cat['name']) ?> (SLA: <?= (int) $cat['sla_resolve_hours'] ?> jam)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="editPriority">Prioritas <span class="req">*</span></label>
                    <select id="editPriority" name="priority" class="form-control" required>
                        <?php foreach (['low', 'medium', 'high', 'urgent'] as $pr): ?>
                            <option value="<?= e($pr) ?>" <?= $old['priority'] === $pr ? 'selected' : '' ?>><?= e(priorityLabel($pr)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="photoEditInput">Ganti Foto Bukti Awal (Opsional)</label>
                    <div class="file-dropzone" data-dropzone>
                        <span class="file-dropzone-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        </span>
                        <span class="file-dropzone-text">
                            <span class="file-dropzone-title">Pilih foto baru (kosongkan jika tetap)</span>
                            <span class="file-dropzone-sub">Format JPG, PNG, WEBP &middot; Maksimal 2 MB</span>
                        </span>
                        <img class="file-dropzone-preview" alt="Pratinjau foto">
                        <button type="button" class="btn btn-outline btn-xs file-dropzone-clear" hidden>Batalkan</button>
                        <input type="file" id="photoEditInput" name="photo_before" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <?php if (!empty($complaint['photo_before_id'])): ?>
                        <div class="form-hint" style="display:flex;align-items:center;gap:8px;margin-top:6px;">
                            <img src="<?= e(url('media', ['id' => $complaint['photo_before_id']])) ?>" alt="Foto saat ini" style="width:32px;height:32px;border-radius:6px;object-fit:cover;border:1px solid var(--slate-200);" data-lightbox>
                            <span>Foto bukti awal sudah tersimpan (klik gambar kecil untuk perbesar).</span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group full-span">
                    <label class="form-label" for="editTitle">Judul Keluhan <span class="req">*</span></label>
                    <input type="text" id="editTitle" name="title" class="form-control" value="<?= e($old['title']) ?>" maxlength="160" required>
                </div>

                <div class="form-group full-span">
                    <label class="form-label" for="editDesc">Deskripsi Detail <span class="req">*</span></label>
                    <textarea id="editDesc" name="description" class="form-control" rows="5" required><?= e($old['description']) ?></textarea>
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
