<?php
declare(strict_types=1);

RBAC::requirePermission('complaints.create');

$db = Database::getInstance();
$user = Auth::user();
$canViewAll = can('complaints.view_all');

// Daftar unit: tenant hanya melihat unitnya sendiri (fallback ke semua unit occupied jika belum ditautkan)
if ($canViewAll) {
    $units = $db->query(
        'SELECT u.id, u.unit_code, u.building_name, u.floor, u.tenant_user_id, usr.full_name AS tenant_name
         FROM units u
         LEFT JOIN users usr ON usr.id = u.tenant_user_id
         ORDER BY u.unit_code ASC'
    );
} else {
    $units = $db->query(
        'SELECT u.id, u.unit_code, u.building_name, u.floor, u.tenant_user_id, usr.full_name AS tenant_name
         FROM units u
         LEFT JOIN users usr ON usr.id = u.tenant_user_id
         WHERE u.tenant_user_id = ?
         ORDER BY u.unit_code ASC',
        [(int) $user['id']]
    );
    if (empty($units)) {
        $units = $db->query(
            'SELECT u.id, u.unit_code, u.building_name, u.floor, u.tenant_user_id, usr.full_name AS tenant_name
             FROM units u
             LEFT JOIN users usr ON usr.id = u.tenant_user_id
             WHERE u.status = ?
             ORDER BY u.unit_code ASC',
            ['occupied']
        );
    }
}

$categories = $db->query('SELECT * FROM complaint_categories WHERE is_active = 1 ORDER BY name ASC');
$errors = [];
$old = [
    'unit_id'     => (int) ($units[0]['id'] ?? 0),
    'category_id' => (int) ($categories[0]['id'] ?? 0),
    'priority'    => 'medium',
    'title'       => '',
    'description' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['unit_id']     = (int) ($_POST['unit_id'] ?? 0);
    $old['category_id'] = (int) ($_POST['category_id'] ?? 0);
    $old['priority']    = (string) ($_POST['priority'] ?? 'medium');
    $old['title']       = trim((string) ($_POST['title'] ?? ''));
    $old['description'] = trim((string) ($_POST['description'] ?? ''));

    if ($old['unit_id'] <= 0) $errors[] = 'Unit properti wajib dipilih.';
    if ($old['category_id'] <= 0) $errors[] = 'Kategori keluhan wajib dipilih.';
    if (!in_array($old['priority'], ['low', 'medium', 'high', 'urgent'], true)) $errors[] = 'Prioritas tidak valid.';
    if ($old['title'] === '' || mb_strlen($old['title']) < 5) $errors[] = 'Judul keluhan minimal 5 karakter.';
    if ($old['description'] === '' || mb_strlen($old['description']) < 10) $errors[] = 'Deskripsi keluhan minimal 10 karakter.';

    $unitRow = $db->fetchOne('SELECT * FROM units WHERE id = ?', [$old['unit_id']]);
    $catRow = $db->fetchOne('SELECT * FROM complaint_categories WHERE id = ?', [$old['category_id']]);
    if (!$unitRow) $errors[] = 'Unit yang dipilih tidak ditemukan.';
    if (!$catRow) $errors[] = 'Kategori yang dipilih tidak ditemukan.';

    // Proteksi IDOR: Tenant hanya boleh membuat keluhan untuk unit miliknya sendiri
    if ($unitRow && !$canViewAll) {
        $ownedCount = (int) $db->fetchColumn('SELECT COUNT(*) FROM units WHERE tenant_user_id = ?', [(int) $user['id']]);
        $isOwnedUnit = (int) ($unitRow['tenant_user_id'] ?? 0) === (int) $user['id'];
        if ($ownedCount > 0 && !$isOwnedUnit) {
            Logger::log('access_denied', 'complaints', (int) $unitRow['id'], "Upaya IDOR: Tenant {$user['full_name']} mencoba membuat tiket untuk unit bukan miliknya ({$unitRow['unit_code']}).");
            http_response_code(403);
            $requiredPermission = 'complaints.view_all';
            require dirname(__DIR__, 2) . '/views/layouts/403.php';
            exit;
        }
    }

    // Validasi awal file sebelum insert agar tidak membuat tiket gagal
    $hasUpload = isset($_FILES['photo_before']) && ($_FILES['photo_before']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($hasUpload && empty($errors)) {
        $f = $_FILES['photo_before'];
        if (($f['error'] ?? 0) !== UPLOAD_ERR_OK) {
            $errors[] = 'Gagal mengunggah foto bukti.';
        } elseif (($f['size'] ?? 0) > (int) appConfig('max_upload_size', 2 * 1024 * 1024)) {
            $errors[] = 'Ukuran foto bukti maksimal 2 MB.';
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string) $finfo->file((string) $f['tmp_name']);
            $allowed = appConfig('allowed_mimes', []);
            if (!isset($allowed[$mime])) {
                $errors[] = 'Format file ditolak (' . $mime . '). Hanya menerima gambar JPG, PNG, atau WEBP.';
            }
        }
    }

    if (empty($errors)) {
        $ticketNumber = generateTicketNumber();
        $slaHours = (int) ($catRow['sla_resolve_hours'] ?? 24);
        $createdAt = now();
        $dueAt = date('Y-m-d H:i:s', strtotime("+{$slaHours} hours"));
        $tenantId = $canViewAll && !empty($unitRow['tenant_user_id'])
            ? (int) $unitRow['tenant_user_id']
            : (int) $user['id'];

        $complaintId = $db->insert(
            'INSERT INTO complaints (ticket_number, tenant_id, unit_id, category_id, title, description, priority, status, due_at, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$ticketNumber, $tenantId, $old['unit_id'], $old['category_id'], $old['title'], $old['description'], $old['priority'], 'open', $dueAt, $createdAt, $createdAt]
        );

        $photoNote = '';
        if ($hasUpload) {
            $up = saveComplaintMedia($_FILES['photo_before'], $complaintId, 'before', (int) $user['id']);
            if ($up['ok'] && !empty($up['id'])) {
                $db->execute('UPDATE complaints SET photo_before_id = ? WHERE id = ?', [(int) $up['id'], $complaintId]);
                $photoNote = ' beserta lampiran foto bukti kondisi awal.';
            }
        }

        $db->execute(
            'INSERT INTO complaint_logs (complaint_id, user_id, action_type, old_status, new_status, note, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$complaintId, (int) $user['id'], 'created', null, 'open', 'Tiket keluhan baru dibuat' . $photoNote, $createdAt]
        );

        Logger::log('create', 'complaints', $complaintId, "Membuat tiket keluhan {$ticketNumber} ({$old['title']}).");
        flash('success', "Tiket keluhan {$ticketNumber} berhasil dibuat! Target SLA: {$slaHours} jam.");
        redirect(url('complaint_detail', ['id' => $complaintId]));
    }
}

$pageTitle = 'Buat Tiket Keluhan';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Buat Tiket Keluhan Baru</h2>
        <p class="page-subtitle">Laporkan kendala teknis atau fasilitas pada unit gedung untuk segera ditindaklanjuti.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('complaints')) ?>">&larr; Kembali</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Formulir Laporan Complaint</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('complaint_create')) ?>" enctype="multipart/form-data">
            <?= CSRF::field() ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">Unit Properti <span class="req">*</span></label>
                    <select name="unit_id" class="form-control" required>
                        <option value="">-- Pilih Unit --</option>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= $old['unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['unit_code']) ?> — <?= e($u['building_name']) ?> (<?= e($u['floor']) ?>)<?= $u['tenant_name'] ? ' [' . e($u['tenant_name']) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Kategori Keluhan &amp; SLA <span class="req">*</span></label>
                    <select name="category_id" class="form-control" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $old['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                [<?= e($cat['code']) ?>] <?= e($cat['name']) ?> (SLA: <?= (int) $cat['sla_resolve_hours'] ?> jam)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Tingkat Prioritas <span class="req">*</span></label>
                    <select name="priority" class="form-control" required>
                        <option value="low" <?= $old['priority'] === 'low' ? 'selected' : '' ?>>Rendah (Low)</option>
                        <option value="medium" <?= $old['priority'] === 'medium' ? 'selected' : '' ?>>Sedang (Medium)</option>
                        <option value="high" <?= $old['priority'] === 'high' ? 'selected' : '' ?>>Tinggi (High)</option>
                        <option value="urgent" <?= $old['priority'] === 'urgent' ? 'selected' : '' ?>>Mendesak (Urgent)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="photoBeforeInput">Foto Bukti Kondisi Awal (Opsional)</label>
                    <label class="file-dropzone" for="photoBeforeInput">
                        <span class="file-dropzone-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        </span>
                        <span class="file-dropzone-text">
                            <span class="file-dropzone-title">Pilih atau seret foto bukti ke sini</span>
                            <span class="file-dropzone-sub">Format JPG, PNG, WEBP &middot; Maksimal 2 MB</span>
                        </span>
                        <img class="file-dropzone-preview" src="" alt="Pratinjau foto">
                        <input type="file" id="photoBeforeInput" name="photo_before" accept="image/jpeg,image/png,image/webp">
                    </label>
                </div>

                <div class="form-group full-span">
                    <label class="form-label">Judul Keluhan <span class="req">*</span></label>
                    <input type="text" name="title" class="form-control" value="<?= e($old['title']) ?>" placeholder="Contoh: Kebocoran pipa di bawah wastafel kamar mandi" maxlength="160" required>
                </div>

                <div class="form-group full-span">
                    <label class="form-label">Deskripsi Detail Masalah <span class="req">*</span></label>
                    <textarea name="description" class="form-control" rows="5" placeholder="Jelaskan lokasi spesifik kerusakan, kapan mulai terjadi, dan dampaknya..." required><?= e($old['description']) ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Kirim Tiket Keluhan</button>
                <a class="btn btn-outline" href="<?= e(url('complaints')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
