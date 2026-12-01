<?php
declare(strict_types=1);

RBAC::requirePermission('complaints.create');

$db = Database::getInstance();
$user = Auth::user();
$canViewAll = can('complaints.view_all');

// Daftar unit: tenant hanya melihat unit yang terhubung ke akunnya sendiri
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
}

$categories = $db->query('SELECT * FROM complaint_categories WHERE is_active = 1 ORDER BY name ASC');
$errors = [];
$old = [
    'unit_id'     => count($units) === 1 ? (int) $units[0]['id'] : 0,
    'category_id' => 0,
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

    if (!$canViewAll && empty($units)) {
        $errors[] = 'Akun Anda belum terhubung ke unit properti mana pun. Hubungi Building Management.';
    }
    if ($old['unit_id'] <= 0) $errors[] = 'Unit properti wajib dipilih.';
    if ($old['category_id'] <= 0) $errors[] = 'Kategori keluhan wajib dipilih.';
    if (!in_array($old['priority'], ['low', 'medium', 'high', 'urgent'], true)) $errors[] = 'Prioritas tidak valid.';
    if ($old['title'] === '' || mb_strlen($old['title']) < 5) $errors[] = 'Judul keluhan minimal 5 karakter.';
    if (mb_strlen($old['title']) > 160) $errors[] = 'Judul keluhan maksimal 160 karakter.';
    if ($old['description'] === '' || mb_strlen($old['description']) < 10) $errors[] = 'Deskripsi keluhan minimal 10 karakter.';

    $unitRow = $old['unit_id'] > 0 ? $db->fetchOne('SELECT * FROM units WHERE id = ?', [$old['unit_id']]) : null;
    $catRow = $old['category_id'] > 0 ? $db->fetchOne('SELECT * FROM complaint_categories WHERE id = ? AND is_active = 1', [$old['category_id']]) : null;
    if ($old['unit_id'] > 0 && !$unitRow) $errors[] = 'Unit yang dipilih tidak ditemukan.';
    if ($old['category_id'] > 0 && !$catRow) $errors[] = 'Kategori yang dipilih tidak ditemukan atau tidak aktif.';

    // Proteksi IDOR ketat: Tenant wajib hanya boleh membuat keluhan untuk unit miliknya sendiri
    if ($unitRow && !$canViewAll && (int) ($unitRow['tenant_user_id'] ?? 0) !== (int) $user['id']) {
        Logger::log('access_denied', 'complaints', (int) $unitRow['id'], "Upaya IDOR: Tenant {$user['full_name']} mencoba membuat tiket untuk unit bukan miliknya ({$unitRow['unit_code']}).");
        http_response_code(403);
        $requiredPermission = 'complaints.view_all';
        require dirname(__DIR__, 2) . '/views/layouts/403.php';
        exit;
    }

    // Validasi awal file sebelum insert agar tidak membuat tiket gagal
    $hasUpload = isset($_FILES['photo_before']) && ($_FILES['photo_before']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($hasUpload && empty($errors)) {
        $f = $_FILES['photo_before'];
        $fErr = (int) ($f['error'] ?? 0);
        if (in_array($fErr, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            $errors[] = 'Ukuran foto bukti maksimal 2 MB.';
        } elseif ($fErr !== UPLOAD_ERR_OK) {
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
        $slaHours = (int) ($catRow['sla_resolve_hours'] ?? 24);
        $createdAt = now();
        $dueAt = date('Y-m-d H:i:s', strtotime("+{$slaHours} hours"));
        $tenantId = $canViewAll && !empty($unitRow['tenant_user_id'])
            ? (int) $unitRow['tenant_user_id']
            : (int) $user['id'];

        $complaintId = 0;
        $ticketNumber = '';
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $ticketNumber = generateTicketNumber();
            try {
                $complaintId = $db->insert(
                    'INSERT INTO complaints (ticket_number, tenant_id, unit_id, category_id, title, description, priority, status, due_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$ticketNumber, $tenantId, $old['unit_id'], $old['category_id'], $old['title'], $old['description'], $old['priority'], 'open', $dueAt, $createdAt, $createdAt]
                );
                break;
            } catch (Throwable $insEx) {
                if ($attempt === 2) {
                    throw $insEx;
                }
            }
        }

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
    <div class="alert alert-error" role="alert"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<?php if (!$canViewAll && empty($units)): ?>
    <div class="card">
        <div class="card-body" style="text-align:center;padding:38px 24px;">
            <h3 style="margin:0 0 8px;">Unit Properti Belum Terhubung</h3>
            <p class="text-muted" style="max-width:480px;margin:0 auto 18px;">Akun Anda saat ini belum ditautkan ke unit apartemen/kantor mana pun. Silakan hubungi Building Management untuk penautan unit agar dapat mengirim laporan keluhan.</p>
            <a class="btn btn-outline" href="<?= e(url('complaints')) ?>">Kembali ke Daftar Tiket</a>
        </div>
    </div>
<?php else: ?>
<div class="card">
    <div class="card-header"><h3>Formulir Laporan Complaint</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('complaint_create')) ?>" enctype="multipart/form-data">
            <?= CSRF::field() ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="createUnitId">Unit Properti <span class="req">*</span></label>
                    <select id="createUnitId" name="unit_id" class="form-control" required>
                        <option value="">-- Pilih Unit --</option>
                        <?php foreach ($units as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= $old['unit_id'] === (int) $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['unit_code']) ?> — <?= e($u['building_name']) ?> (<?= e($u['floor']) ?>)<?= $u['tenant_name'] ? ' [' . e($u['tenant_name']) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="createCatId">Kategori Keluhan &amp; SLA <span class="req">*</span></label>
                    <select id="createCatId" name="category_id" class="form-control" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>" <?= $old['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                [<?= e($cat['code']) ?>] <?= e($cat['name']) ?> (SLA: <?= (int) $cat['sla_resolve_hours'] ?> jam)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="createPriority">Tingkat Prioritas <span class="req">*</span></label>
                    <select id="createPriority" name="priority" class="form-control" required>
                        <option value="low" <?= $old['priority'] === 'low' ? 'selected' : '' ?>>Rendah (Low)</option>
                        <option value="medium" <?= $old['priority'] === 'medium' ? 'selected' : '' ?>>Sedang (Medium)</option>
                        <option value="high" <?= $old['priority'] === 'high' ? 'selected' : '' ?>>Tinggi (High)</option>
                        <option value="urgent" <?= $old['priority'] === 'urgent' ? 'selected' : '' ?>>Mendesak (Urgent)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label" for="photoBeforeInput">Foto Bukti Kondisi Awal (Opsional)</label>
                    <div class="file-dropzone" data-dropzone>
                        <span class="file-dropzone-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        </span>
                        <span class="file-dropzone-text">
                            <span class="file-dropzone-title">Pilih atau seret foto bukti ke sini</span>
                            <span class="file-dropzone-sub">Format JPG, PNG, WEBP &middot; Maksimal 2 MB</span>
                        </span>
                        <img class="file-dropzone-preview" alt="Pratinjau foto">
                        <button type="button" class="btn btn-outline btn-xs file-dropzone-clear" hidden>Batalkan</button>
                        <input type="file" id="photoBeforeInput" name="photo_before" accept="image/jpeg,image/png,image/webp">
                    </div>
                </div>

                <div class="form-group full-span">
                    <label class="form-label" for="createTitle">Judul Keluhan <span class="req">*</span></label>
                    <input type="text" id="createTitle" name="title" class="form-control" value="<?= e($old['title']) ?>" placeholder="Contoh: Kebocoran pipa di bawah wastafel kamar mandi" maxlength="160" required>
                </div>

                <div class="form-group full-span">
                    <label class="form-label" for="createDesc">Deskripsi Detail Masalah <span class="req">*</span></label>
                    <textarea id="createDesc" name="description" class="form-control" rows="5" placeholder="Jelaskan lokasi spesifik kerusakan, kapan mulai terjadi, dan dampaknya..." required><?= e($old['description']) ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Kirim Tiket Keluhan</button>
                <a class="btn btn-outline" href="<?= e(url('complaints')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
