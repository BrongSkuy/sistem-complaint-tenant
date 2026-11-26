<?php
declare(strict_types=1);

RBAC::requireAnyPermission(['complaints.view_all', 'complaints.view_own']);

$db = Database::getInstance();
$user = Auth::user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$complaint = $db->fetchOne(
    'SELECT c.*, u.unit_code, u.building_name, u.floor, u.unit_type,
            cat.code AS cat_code, cat.name AS category_name, cat.sla_response_hours, cat.sla_resolve_hours,
            t.full_name AS tenant_name, t.email AS tenant_email, t.phone AS tenant_phone,
            tech.full_name AS tech_name, tech.phone AS tech_phone
     FROM complaints c
     INNER JOIN units u ON u.id = c.unit_id
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users t ON t.id = c.tenant_id
     LEFT JOIN users tech ON tech.id = c.assigned_to
     WHERE c.id = ?
     LIMIT 1',
    [$id]
);

if (!$complaint) {
    flash('error', 'Tiket complaint tidak ditemukan.');
    redirect(url('complaints'));
}

$canViewAll = can('complaints.view_all');
$isOwner = (int) $complaint['tenant_id'] === (int) $user['id'];
$isAssigned = (int) ($complaint['assigned_to'] ?? 0) === (int) $user['id'];

if (!$canViewAll && !$isOwner && !$isAssigned) {
    http_response_code(403);
    $requiredPermission = 'complaints.view_all';
    require dirname(__DIR__, 2) . '/views/layouts/403.php';
    exit;
}

// Proses Aksi POST pada Detail Tiket
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();
    $action = (string) ($_POST['action'] ?? '');
    $ts = now();

    if ($action === 'assign') {
        RBAC::requirePermission('complaints.assign');
        $techId = (int) ($_POST['assigned_to'] ?? 0);
        $priority = (string) ($_POST['priority'] ?? $complaint['priority']);
        $note = trim((string) ($_POST['note'] ?? ''));

        if ($techId <= 0) {
            flash('error', 'Pilih teknisi yang akan ditugaskan.');
            redirect(url('complaint_detail', ['id' => $id]));
        }
        $tech = $db->fetchOne('SELECT id, full_name FROM users WHERE id = ? AND is_active = 1', [$techId]);
        if (!$tech) {
            flash('error', 'Teknisi tidak valid.');
            redirect(url('complaint_detail', ['id' => $id]));
        }

        $oldStatus = (string) $complaint['status'];
        $newStatus = in_array($oldStatus, ['open', 'assigned'], true) ? 'assigned' : $oldStatus;

        $db->execute(
            'UPDATE complaints SET assigned_to = ?, priority = ?, status = ?, updated_at = ? WHERE id = ?',
            [$techId, $priority, $newStatus, $ts, $id]
        );
        $logNote = $note !== '' ? $note : 'Tiket ditugaskan kepada teknisi ' . $tech['full_name'] . '.';
        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, (int) $user['id'], 'assigned', $oldStatus, $newStatus, $logNote, $ts]
        );
        Logger::log('assign', 'complaints', $id, "Menugaskan {$complaint['ticket_number']} kepada {$tech['full_name']}.");
        flash('success', "Tiket berhasil ditugaskan kepada {$tech['full_name']}.");
        redirect(url('complaint_detail', ['id' => $id]));
    }

    if ($action === 'reject') {
        RBAC::requirePermission('complaints.assign');
        $reason = trim((string) ($_POST['reason'] ?? ''));
        if ($reason === '') {
            flash('error', 'Alasan penolakan wajib diisi.');
            redirect(url('complaint_detail', ['id' => $id]));
        }
        $oldStatus = (string) $complaint['status'];
        $db->execute(
            'UPDATE complaints SET status = ?, resolution_notes = ?, closed_at = ?, updated_at = ? WHERE id = ?',
            ['rejected', $reason, $ts, $ts, $id]
        );
        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, (int) $user['id'], 'rejected', $oldStatus, 'rejected', $reason, $ts]
        );
        Logger::log('reject', 'complaints', $id, "Menolak tiket {$complaint['ticket_number']}.");
        flash('success', 'Tiket telah ditandai sebagai Ditolak.');
        redirect(url('complaint_detail', ['id' => $id]));
    }

    if ($action === 'progress') {
        RBAC::requirePermission('complaints.process');
        $newStatus = (string) ($_POST['new_status'] ?? 'in_progress');
        $resNotes = trim((string) ($_POST['resolution_notes'] ?? ''));
        if (!in_array($newStatus, ['in_progress', 'resolved'], true)) {
            flash('error', 'Status pengerjaan tidak valid.');
            redirect(url('complaint_detail', ['id' => $id]));
        }
        if ($resNotes === '') {
            flash('error', 'Catatan tindakan perbaikan wajib diisi.');
            redirect(url('complaint_detail', ['id' => $id]));
        }

        $photoAfterId = $complaint['photo_after_id'] ? (int) $complaint['photo_after_id'] : null;
        if (isset($_FILES['photo_after']) && ($_FILES['photo_after']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveComplaintMedia($_FILES['photo_after'], $id, 'after', (int) $user['id']);
            if (!$up['ok']) {
                flash('error', $up['error']);
                redirect(url('complaint_detail', ['id' => $id]));
            }
            $photoAfterId = (int) $up['id'];
        }

        $oldStatus = (string) $complaint['status'];
        $resolvedAt = $newStatus === 'resolved' ? $ts : ($complaint['resolved_at'] ?: null);
        $assignedTo = $complaint['assigned_to'] ? (int) $complaint['assigned_to'] : (int) $user['id'];

        $db->execute(
            'UPDATE complaints SET status = ?, assigned_to = ?, resolution_notes = ?, photo_after_id = ?, resolved_at = ?, updated_at = ? WHERE id = ?',
            [$newStatus, $assignedTo, $resNotes, $photoAfterId, $resolvedAt, $ts, $id]
        );
        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, (int) $user['id'], $newStatus === 'resolved' ? 'resolved' : 'status_changed', $oldStatus, $newStatus, $resNotes, $ts]
        );
        Logger::log('update', 'complaints', $id, "Update progres {$complaint['ticket_number']} -> {$newStatus}.");
        flash('success', 'Progres pengerjaan tiket berhasil diperbarui.');
        redirect(url('complaint_detail', ['id' => $id]));
    }

    if ($action === 'close_rate') {
        RBAC::requirePermission('complaints.close');
        if (!$canViewAll && !$isOwner) {
            flash('error', 'Anda hanya dapat menutup tiket milik sendiri.');
            redirect(url('complaint_detail', ['id' => $id]));
        }
        $rating = (int) ($_POST['rating'] ?? 5);
        $feedback = trim((string) ($_POST['feedback_text'] ?? ''));
        if ($rating < 1 || $rating > 5) $rating = 5;

        $oldStatus = (string) $complaint['status'];
        $db->execute(
            'UPDATE complaints SET status = ?, rating = ?, feedback_text = ?, closed_at = ?, updated_at = ? WHERE id = ?',
            ['closed', $rating, $feedback !== '' ? $feedback : null, $ts, $ts, $id]
        );
        $logNote = "Tiket dikonfirmasi selesai & ditutup dengan rating {$rating}/5." . ($feedback !== '' ? " Ulasan: {$feedback}" : '');
        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, (int) $user['id'], 'closed', $oldStatus, 'closed', $logNote, $ts]
        );
        Logger::log('close', 'complaints', $id, "Menutup tiket {$complaint['ticket_number']} dengan rating {$rating}/5.");
        flash('success', 'Terima kasih! Tiket telah ditutup dan rating Anda tercatat.');
        redirect(url('complaint_detail', ['id' => $id]));
    }

    if ($action === 'comment') {
        $note = trim((string) ($_POST['note'] ?? ''));
        if ($note === '') {
            flash('error', 'Komentar tidak boleh kosong.');
            redirect(url('complaint_detail', ['id' => $id]));
        }
        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, (int) $user['id'], 'comment', $complaint['status'], $complaint['status'], $note, $ts]
        );
        flash('success', 'Komentar berhasil ditambahkan ke timeline tiket.');
        redirect(url('complaint_detail', ['id' => $id]));
    }
}

[$logs, $technicians] = $db->queryBatch([
    [
        'sql'    => 'SELECT l.*, u.full_name AS author_name, r.name AS author_role
                     FROM complaint_logs l
                     LEFT JOIN users u ON u.id = l.user_id
                     LEFT JOIN roles r ON r.id = u.role_id
                     WHERE l.complaint_id = ?
                     ORDER BY l.created_at DESC, l.id DESC',
        'params' => [$id],
    ],
    [
        'sql'    => "SELECT u.id, u.full_name, u.phone
                     FROM users u
                     INNER JOIN roles r ON r.id = u.role_id
                     WHERE r.slug IN ('technician', 'building_manager', 'super_admin') AND u.is_active = 1
                     ORDER BY (CASE WHEN r.slug = 'technician' THEN 0 ELSE 1 END), u.full_name ASC",
        'params' => [],
    ],
]);

$canEdit = can('complaints.edit') && ($canViewAll || ($isOwner && $complaint['status'] === 'open'));

$pageTitle = 'Detail Tiket ' . $complaint['ticket_number'];
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:4px;">
            <span class="ticket-code" style="font-size:14px;"><?= e($complaint['ticket_number']) ?></span>
            <?= complaintStatusBadge((string) $complaint['status']) ?>
            <?= priorityBadge((string) $complaint['priority']) ?>
            <?= slaBadge($complaint['due_at'] ? (string) $complaint['due_at'] : null, (string) $complaint['status']) ?>
        </div>
        <h2><?= e($complaint['title']) ?></h2>
        <p class="page-subtitle">Dilaporkan pada <?= e(formatDateTime((string) $complaint['created_at'])) ?> oleh <strong><?= e($complaint['tenant_name']) ?></strong></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('complaints')) ?>">&larr; Daftar Tiket</a>
        <?php if ($canEdit): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('complaint_edit', ['id' => $id])) ?>">Edit Tiket</a>
        <?php endif; ?>
        <?php if (can('complaints.delete')): ?>
            <form class="inline-form" method="post" action="<?= e(url('complaint_delete')) ?>" data-confirm="Hapus permanen tiket <?= e($complaint['ticket_number']) ?> beserta seluruh riwayat dan lampirannya?">
                <?= CSRF::field() ?>
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="btn btn-danger-outline btn-sm">Hapus</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid-detail">
    <div>
        <div class="card">
            <div class="card-header"><h3>Uraian Keluhan &amp; Bukti Foto</h3></div>
            <div class="card-body">
                <p style="margin:0 0 14px;white-space:pre-line;"><?= e($complaint['description']) ?></p>

                <?php if (!empty($complaint['resolution_notes'])): ?>
                    <div style="background:var(--teal-50);border:1px solid #99f6e4;border-radius:8px;padding:12px 14px;margin-bottom:14px;">
                        <strong style="display:block;font-size:12px;text-transform:uppercase;color:var(--teal-800);margin-bottom:4px;">Catatan Penanganan / Resolusi</strong>
                        <div style="white-space:pre-line;color:var(--navy-800);"><?= e($complaint['resolution_notes']) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($complaint['rating'])): ?>
                    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 14px;margin-bottom:14px;">
                        <strong style="display:block;font-size:12px;text-transform:uppercase;color:var(--amber-700);margin-bottom:4px;">Penilaian Kepuasan Tenant</strong>
                        <div><?= renderStars((int) $complaint['rating']) ?></div>
                        <?php if (!empty($complaint['feedback_text'])): ?>
                            <p style="margin:6px 0 0;color:var(--navy-800);font-style:italic;">"<?= e($complaint['feedback_text']) ?>"</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($complaint['photo_before_id']) || !empty($complaint['photo_after_id'])): ?>
                    <div class="evidence-grid">
                        <?php if (!empty($complaint['photo_before_id'])): ?>
                            <div class="evidence-box">
                                <img src="<?= e(url('media', ['id' => $complaint['photo_before_id']])) ?>" alt="Foto Sebelum Perbaikan" data-lightbox>
                                <div class="evidence-cap">Bukti Kondisi Awal (Klik untuk perbesar)</div>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($complaint['photo_after_id'])): ?>
                            <div class="evidence-box">
                                <img src="<?= e(url('media', ['id' => $complaint['photo_after_id']])) ?>" alt="Foto Sesudah Perbaikan" data-lightbox>
                                <div class="evidence-cap">Bukti Sesudah Perbaikan (Klik untuk perbesar)</div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3>Timeline Progres &amp; Komunikasi (<?= count($logs) ?>)</h3></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('complaint_detail', ['id' => $id])) ?>" style="margin-bottom:20px;">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="action" value="comment">
                    <div class="form-group" style="margin-bottom:8px;">
                        <label class="form-label">Tambah Komentar / Pembaruan</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Tulis pesan tindak lanjut untuk penghuni, manager, atau teknisi..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-outline btn-sm">Kirim Komentar</button>
                </form>

                <ul class="timeline">
                    <?php foreach ($logs as $lg): ?>
                    <li class="timeline-item">
                        <span class="timeline-dot"></span>
                        <div class="timeline-head">
                            <div>
                                <span class="timeline-author"><?= e($lg['author_name'] ?? 'Sistem') ?></span>
                                <?php if (!empty($lg['author_role'])): ?>
                                    <span class="text-muted"> &middot; <?= e($lg['author_role']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($lg['new_status']) && $lg['old_status'] !== $lg['new_status']): ?>
                                    <span style="margin-left:6px;"><?= complaintStatusBadge((string) $lg['new_status']) ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="timeline-time"><?= e(formatDateTime((string) $lg['created_at'])) ?></span>
                        </div>
                        <p class="timeline-note"><?= e($lg['note']) ?></p>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-header"><h3>Informasi Tiket</h3></div>
            <div class="card-body">
                <div class="meta-list">
                    <div class="meta-item">
                        <label>Unit Properti</label>
                        <div class="val"><?= e($complaint['unit_code']) ?></div>
                        <div class="cell-sub"><?= e($complaint['building_name']) ?>, <?= e($complaint['floor']) ?></div>
                    </div>
                    <div class="meta-item">
                        <label>Kategori &amp; SLA</label>
                        <div class="val">[<?= e($complaint['cat_code']) ?>] <?= e($complaint['category_name']) ?></div>
                        <div class="cell-sub">Target <?= (int) $complaint['sla_resolve_hours'] ?> jam</div>
                    </div>
                    <div class="meta-item">
                        <label>Pelapor (Tenant)</label>
                        <div class="val"><?= e($complaint['tenant_name']) ?></div>
                        <div class="cell-sub"><?= e($complaint['tenant_phone'] ?: $complaint['tenant_email']) ?></div>
                    </div>
                    <div class="meta-item">
                        <label>Teknisi Ditugaskan</label>
                        <div class="val"><?= e($complaint['tech_name'] ?? 'Belum ditentukan') ?></div>
                        <div class="cell-sub"><?= e($complaint['tech_phone'] ?? '-') ?></div>
                    </div>
                    <div class="meta-item">
                        <label>Batas Waktu SLA</label>
                        <div class="val"><?= e(formatDateTime($complaint['due_at'] ? (string) $complaint['due_at'] : null)) ?></div>
                    </div>
                    <div class="meta-item">
                        <label>Waktu Selesai</label>
                        <div class="val"><?= e(formatDateTime($complaint['resolved_at'] ? (string) $complaint['resolved_at'] : null)) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (can('complaints.assign') && !in_array($complaint['status'], ['closed', 'rejected'], true)): ?>
        <div class="card">
            <div class="card-header"><h3>Penugasan Teknisi (Manager)</h3></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('complaint_detail', ['id' => $id])) ?>">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="action" value="assign">
                    <div class="form-group">
                        <label class="form-label">Pilih Teknisi <span class="req">*</span></label>
                        <select name="assigned_to" class="form-control" required>
                            <option value="">-- Pilih Teknisi --</option>
                            <?php foreach ($technicians as $t): ?>
                                <option value="<?= (int) $t['id'] ?>" <?= (int) ($complaint['assigned_to'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>>
                                    <?= e($t['full_name']) ?> (<?= e($t['phone'] ?: '-') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Prioritas</label>
                        <select name="priority" class="form-control">
                            <?php foreach (['low', 'medium', 'high', 'urgent'] as $pr): ?>
                                <option value="<?= e($pr) ?>" <?= $complaint['priority'] === $pr ? 'selected' : '' ?>><?= e(priorityLabel($pr)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Instruksi Penugasan</label>
                        <input type="text" name="note" class="form-control" placeholder="Catatan singkat untuk teknisi...">
                    </div>
                    <button type="submit" class="btn btn-navy" style="width:100%;">Simpan Penugasan</button>
                </form>

                <?php if ($complaint['status'] === 'open'): ?>
                <hr style="border:none;border-top:1px solid var(--slate-200);margin:16px 0;">
                <form method="post" action="<?= e(url('complaint_detail', ['id' => $id])) ?>" data-confirm="Yakin ingin menolak tiket <?= e($complaint['ticket_number']) ?>? Status tiket akan berubah menjadi Ditolak." data-confirm-label="Ya, Tolak Tiket">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="action" value="reject">
                    <div class="form-group">
                        <label class="form-label">Tolak Tiket (Jika Tidak Valid)</label>
                        <input type="text" name="reason" class="form-control" placeholder="Alasan penolakan..." required>
                    </div>
                    <button type="submit" class="btn btn-danger-outline btn-sm" style="width:100%;">Tolak Tiket</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (can('complaints.process') && !in_array($complaint['status'], ['closed', 'rejected'], true)): ?>
        <div class="card">
            <div class="card-header"><h3>Update Pengerjaan Teknisi</h3></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('complaint_detail', ['id' => $id])) ?>" enctype="multipart/form-data">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="action" value="progress">
                    <div class="form-group">
                        <label class="form-label">Ubah Status Pengerjaan <span class="req">*</span></label>
                        <select name="new_status" class="form-control" required>
                            <option value="in_progress" <?= $complaint['status'] === 'in_progress' ? 'selected' : '' ?>>Sedang Dikerjakan (In Progress)</option>
                            <option value="resolved" <?= $complaint['status'] === 'resolved' ? 'selected' : '' ?>>Selesai Diperbaiki (Resolved)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Catatan Tindakan Perbaikan <span class="req">*</span></label>
                        <textarea name="resolution_notes" class="form-control" rows="3" placeholder="Jelaskan tindakan yang dilakukan atau sparepart yang diganti..." required><?= e($complaint['resolution_notes']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="photoAfterInput">Upload Foto Bukti Sesudah Perbaikan</label>
                        <label class="file-dropzone" for="photoAfterInput">
                            <span class="file-dropzone-icon" aria-hidden="true">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                            </span>
                            <span class="file-dropzone-text">
                                <span class="file-dropzone-title">Pilih foto bukti perbaikan selesai</span>
                                <span class="file-dropzone-sub">Opsional &middot; JPG, PNG, WEBP maks 2 MB</span>
                            </span>
                            <img class="file-dropzone-preview" src="" alt="Pratinjau foto selesai">
                            <input type="file" id="photoAfterInput" name="photo_after" accept="image/jpeg,image/png,image/webp">
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Simpan Progres Pengerjaan</button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if (can('complaints.close') && $complaint['status'] === 'resolved' && ($isOwner || $canViewAll)): ?>
        <div class="card">
            <div class="card-header"><h3>Konfirmasi Selesai &amp; Beri Rating</h3></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('complaint_detail', ['id' => $id])) ?>">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="action" value="close_rate">
                    <div class="form-group">
                        <label class="form-label">Penilaian Layanan <span class="req">*</span></label>
                        <div class="star-picker">
                            <?php for ($s = 5; $s >= 1; $s--): ?>
                                <input type="radio" id="star<?= $s ?>" name="rating" value="<?= $s ?>" <?= $s === 5 ? 'checked' : '' ?>>
                                <label for="star<?= $s ?>" title="<?= $s ?> bintang">&#9733;</label>
                            <?php endfor; ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Ulasan / Masukan</label>
                        <textarea name="feedback_text" class="form-control" rows="3" placeholder="Tulis pengalaman Anda terkait kecepatan & kualitas perbaikan..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;">Konfirmasi &amp; Tutup Tiket</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
