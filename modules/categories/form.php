<?php
declare(strict_types=1);

$db = Database::getInstance();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;

RBAC::requirePermission($isEdit ? 'categories.edit' : 'categories.create');

$cat = $isEdit ? $db->fetchOne('SELECT * FROM complaint_categories WHERE id = ?', [$id]) : null;
if ($isEdit && !$cat) {
    flash('error', 'Kategori keluhan tidak ditemukan.');
    redirect(url('categories'));
}

$errors = [];
$old = [
    'code'               => $cat['code'] ?? '',
    'name'               => $cat['name'] ?? '',
    'description'        => $cat['description'] ?? '',
    'sla_response_hours' => (int) ($cat['sla_response_hours'] ?? 2),
    'sla_resolve_hours'  => (int) ($cat['sla_resolve_hours'] ?? 24),
    'is_active'          => isset($cat['is_active']) ? (int) $cat['is_active'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['code']               = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $old['name']               = trim((string) ($_POST['name'] ?? ''));
    $old['description']        = trim((string) ($_POST['description'] ?? ''));
    $old['sla_response_hours'] = max(1, (int) ($_POST['sla_response_hours'] ?? 2));
    $old['sla_resolve_hours']  = max(1, (int) ($_POST['sla_resolve_hours'] ?? 24));
    $old['is_active']          = isset($_POST['is_active']) ? 1 : 0;

    if ($old['code'] === '' || mb_strlen($old['code']) > 16) $errors[] = 'Kode kategori wajib diisi (maks 16 karakter).';
    if ($old['name'] === '' || mb_strlen($old['name']) > 100) $errors[] = 'Nama kategori wajib diisi (maks 100 karakter).';
    if (mb_strlen($old['description']) > 255) $errors[] = 'Deskripsi cakupan maksimal 255 karakter.';
    if ($old['sla_resolve_hours'] < $old['sla_response_hours']) {
        $errors[] = 'Target SLA Penyelesaian tidak boleh lebih kecil dari SLA Respons.';
    }

    $dup = $db->fetchOne('SELECT id FROM complaint_categories WHERE LOWER(code) = LOWER(?) AND id != ?', [$old['code'], $id]);
    if ($dup) $errors[] = 'Kode kategori "' . $old['code'] . '" sudah digunakan.';

    if (empty($errors)) {
        $ts = now();
        if ($isEdit) {
            $db->execute(
                'UPDATE complaint_categories SET code = ?, name = ?, description = ?, sla_response_hours = ?, sla_resolve_hours = ?, is_active = ?, updated_at = ? WHERE id = ?',
                [$old['code'], $old['name'], $old['description'], $old['sla_response_hours'], $old['sla_resolve_hours'], $old['is_active'], $ts, $id]
            );
            Logger::log('update', 'categories', $id, "Mengubah kategori [{$old['code']}] {$old['name']}.");
            flash('success', "Kategori {$old['name']} berhasil diperbarui.");
        } else {
            $newId = $db->insert(
                'INSERT INTO complaint_categories (code, name, description, sla_response_hours, sla_resolve_hours, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$old['code'], $old['name'], $old['description'], $old['sla_response_hours'], $old['sla_resolve_hours'], $old['is_active'], $ts, $ts]
            );
            Logger::log('create', 'categories', $newId, "Menambahkan kategori [{$old['code']}] {$old['name']}.");
            flash('success', "Kategori {$old['name']} berhasil ditambahkan.");
        }
        redirect(url('categories'));
    }
}

$pageTitle = $isEdit ? 'Edit Kategori & SLA' : 'Tambah Kategori & SLA';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2><?= e($pageTitle) ?></h2>
        <p class="page-subtitle">Tentukan nama kategori dan target SLA penanganan keluhan.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('categories')) ?>">&larr; Kembali</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Data Kategori Keluhan</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('category_form', $isEdit ? ['id' => $id] : [])) ?>">
            <?= CSRF::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label" for="catCode">Kode Kategori <span class="req">*</span></label>
                    <input type="text" id="catCode" name="code" class="form-control" value="<?= e($old['code']) ?>" placeholder="Contoh: NET" maxlength="16" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="catName">Nama Kategori <span class="req">*</span></label>
                    <input type="text" id="catName" name="name" class="form-control" value="<?= e($old['name']) ?>" placeholder="Contoh: Jaringan & Internet Gedung" maxlength="100" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="catSlaResp">Target SLA Respons (Jam) <span class="req">*</span></label>
                    <input type="number" id="catSlaResp" min="1" max="168" name="sla_response_hours" class="form-control" value="<?= (int) $old['sla_response_hours'] ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="catSlaRes">Target SLA Penyelesaian (Jam) <span class="req">*</span></label>
                    <input type="number" id="catSlaRes" min="1" max="720" name="sla_resolve_hours" class="form-control" value="<?= (int) $old['sla_resolve_hours'] ?>" required>
                </div>
                <div class="form-group full-span">
                    <label class="form-label" for="catDesc">Deskripsi Cakupan</label>
                    <textarea id="catDesc" name="description" class="form-control" rows="3" maxlength="255"><?= e($old['description']) ?></textarea>
                </div>
                <div class="form-group full-span">
                    <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                        <input type="checkbox" name="is_active" value="1" <?= $old['is_active'] === 1 ? 'checked' : '' ?>>
                        Kategori aktif dan dapat dipilih pada formulir keluhan
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Tambah Kategori' ?></button>
                <a class="btn btn-outline" href="<?= e(url('categories')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
