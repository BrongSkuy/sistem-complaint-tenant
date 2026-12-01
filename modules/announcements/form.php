<?php
declare(strict_types=1);

$db = Database::getInstance();
$user = Auth::user();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;

RBAC::requirePermission($isEdit ? 'announcements.edit' : 'announcements.create');

$ann = $isEdit ? $db->fetchOne('SELECT * FROM announcements WHERE id = ?', [$id]) : null;
if ($isEdit && !$ann) {
    flash('error', 'Pengumuman tidak ditemukan.');
    redirect(url('announcements'));
}

$errors = [];
$old = [
    'title'        => $ann['title'] ?? '',
    'content'      => $ann['content'] ?? '',
    'category'     => $ann['category'] ?? 'maintenance',
    'start_date'   => $ann['start_date'] ?? date('Y-m-d'),
    'end_date'     => $ann['end_date'] ?? date('Y-m-d', strtotime('+7 days')),
    'is_published' => isset($ann['is_published']) ? (int) $ann['is_published'] : 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['title']        = trim((string) ($_POST['title'] ?? ''));
    $old['content']      = trim((string) ($_POST['content'] ?? ''));
    $old['category']     = (string) ($_POST['category'] ?? 'general');
    $old['start_date']   = trim((string) ($_POST['start_date'] ?? ''));
    $old['end_date']     = trim((string) ($_POST['end_date'] ?? ''));
    $old['is_published'] = isset($_POST['is_published']) ? 1 : 0;

    if ($old['title'] === '' || mb_strlen($old['title']) > 160) $errors[] = 'Judul pengumuman wajib diisi (maks 160 karakter).';
    if ($old['content'] === '') $errors[] = 'Isi pengumuman wajib diisi.';
    if (!in_array($old['category'], ['maintenance', 'utilities', 'security', 'general'], true)) $errors[] = 'Kategori tidak valid.';
    if (!isValidDateYmd($old['start_date']) || !isValidDateYmd($old['end_date'])) {
        $errors[] = 'Periode tanggal tayang tidak valid (gunakan format YYYY-MM-DD).';
    } elseif ($old['end_date'] < $old['start_date']) {
        $errors[] = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
    }

    if (empty($errors)) {
        $ts = now();
        if ($isEdit) {
            $db->execute(
                'UPDATE announcements SET title = ?, content = ?, category = ?, start_date = ?, end_date = ?, is_published = ?, updated_at = ? WHERE id = ?',
                [$old['title'], $old['content'], $old['category'], $old['start_date'], $old['end_date'], $old['is_published'], $ts, $id]
            );
            Logger::log('update', 'announcements', $id, "Mengubah pengumuman: {$old['title']}.");
            flash('success', 'Pengumuman berhasil diperbarui.');
        } else {
            $newId = $db->insert(
                'INSERT INTO announcements (title, content, category, start_date, end_date, is_published, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$old['title'], $old['content'], $old['category'], $old['start_date'], $old['end_date'], $old['is_published'], (int) $user['id'], $ts, $ts]
            );
            Logger::log('create', 'announcements', $newId, "Membuat pengumuman baru: {$old['title']}.");
            flash('success', 'Pengumuman baru berhasil dipublikasikan.');
        }
        redirect(url('announcements'));
    }
}

$pageTitle = $isEdit ? 'Edit Pengumuman' : 'Buat Pengumuman Baru';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2><?= e($pageTitle) ?></h2>
        <p class="page-subtitle">Publikasikan jadwal pemeliharaan atau informasi penting bagi seluruh tenant.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('announcements')) ?>">&larr; Kembali</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Formulir Pengumuman Gedung</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('announcement_form', $isEdit ? ['id' => $id] : [])) ?>">
            <?= CSRF::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group full-span">
                    <label class="form-label" for="annTitle">Judul Pengumuman <span class="req">*</span></label>
                    <input type="text" id="annTitle" name="title" class="form-control" value="<?= e($old['title']) ?>" maxlength="160" required>
                </div>
                <div class="form-group full-span">
                    <label class="form-label" for="annCategory">Kategori <span class="req">*</span></label>
                    <select id="annCategory" name="category" class="form-control" required>
                        <option value="maintenance" <?= $old['category'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                        <option value="utilities" <?= $old['category'] === 'utilities' ? 'selected' : '' ?>>Utilitas (Listrik/Air)</option>
                        <option value="security" <?= $old['category'] === 'security' ? 'selected' : '' ?>>Keamanan</option>
                        <option value="general" <?= $old['category'] === 'general' ? 'selected' : '' ?>>Umum</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="annStartDate">Tanggal Mulai Tayang <span class="req">*</span></label>
                    <input type="date" id="annStartDate" name="start_date" class="form-control" value="<?= e($old['start_date']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="annEndDate">Tanggal Selesai Tayang <span class="req">*</span></label>
                    <input type="date" id="annEndDate" name="end_date" class="form-control" value="<?= e($old['end_date']) ?>" required>
                </div>
                <div class="form-group full-span">
                    <label class="form-label" for="annContent">Isi Pengumuman <span class="req">*</span></label>
                    <textarea id="annContent" name="content" class="form-control" rows="5" required><?= e($old['content']) ?></textarea>
                </div>
                <div class="form-group full-span">
                    <label style="display:inline-flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                        <input type="checkbox" name="is_published" value="1" <?= $old['is_published'] === 1 ? 'checked' : '' ?>>
                        Publikasikan langsung ke dashboard penghuni &amp; staf
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Publikasikan Pengumuman' ?></button>
                <a class="btn btn-outline" href="<?= e(url('announcements')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
