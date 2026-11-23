<?php
declare(strict_types=1);

$db = Database::getInstance();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;

RBAC::requirePermission($isEdit ? 'units.edit' : 'units.create');

$unit = $isEdit ? $db->fetchOne('SELECT * FROM units WHERE id = ?', [$id]) : null;
if ($isEdit && !$unit) {
    flash('error', 'Data unit properti tidak ditemukan.');
    redirect(url('units'));
}

$tenants = $db->query(
    "SELECT u.id, u.full_name, u.email
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'tenant' AND u.is_active = 1
     ORDER BY u.full_name ASC"
);

$errors = [];
$old = [
    'unit_code'      => $unit['unit_code'] ?? '',
    'building_name'  => $unit['building_name'] ?? 'Tower A (Residential)',
    'floor'          => $unit['floor'] ?? 'Lantai 1',
    'unit_type'      => $unit['unit_type'] ?? 'Apartemen 2BR',
    'area_sqm'       => (string) ($unit['area_sqm'] ?? '45.0'),
    'status'         => $unit['status'] ?? 'vacant',
    'tenant_user_id' => $unit['tenant_user_id'] ? (int) $unit['tenant_user_id'] : 0,
    'notes'          => $unit['notes'] ?? '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();

    $old['unit_code']      = strtoupper(trim((string) ($_POST['unit_code'] ?? '')));
    $old['building_name']  = trim((string) ($_POST['building_name'] ?? ''));
    $old['floor']          = trim((string) ($_POST['floor'] ?? ''));
    $old['unit_type']      = trim((string) ($_POST['unit_type'] ?? ''));
    $old['area_sqm']       = trim((string) ($_POST['area_sqm'] ?? '0'));
    $old['status']         = (string) ($_POST['status'] ?? 'vacant');
    $old['tenant_user_id'] = (int) ($_POST['tenant_user_id'] ?? 0);
    $old['notes']          = trim((string) ($_POST['notes'] ?? ''));

    if ($old['unit_code'] === '') $errors[] = 'Kode unit wajib diisi.';
    if ($old['building_name'] === '') $errors[] = 'Nama gedung/tower wajib diisi.';
    if ($old['floor'] === '') $errors[] = 'Lantai wajib diisi.';
    if ($old['unit_type'] === '') $errors[] = 'Tipe unit wajib diisi.';
    if (!in_array($old['status'], ['occupied', 'vacant', 'maintenance'], true)) $errors[] = 'Status unit tidak valid.';

    $dup = $db->fetchOne(
        'SELECT id FROM units WHERE LOWER(unit_code) = LOWER(?) AND id != ?',
        [$old['unit_code'], $id]
    );
    if ($dup) $errors[] = 'Kode unit "' . $old['unit_code'] . '" sudah terdaftar.';

    if (empty($errors)) {
        $tenantId = $old['tenant_user_id'] > 0 ? $old['tenant_user_id'] : null;
        $area = max(0.0, (float) $old['area_sqm']);
        $ts = now();

        if ($isEdit) {
            $db->execute(
                'UPDATE units SET unit_code = ?, building_name = ?, floor = ?, unit_type = ?, area_sqm = ?, status = ?, tenant_user_id = ?, notes = ?, updated_at = ? WHERE id = ?',
                [$old['unit_code'], $old['building_name'], $old['floor'], $old['unit_type'], $area, $old['status'], $tenantId, $old['notes'], $ts, $id]
            );
            Logger::log('update', 'units', $id, "Mengubah data unit {$old['unit_code']}.");
            flash('success', "Unit {$old['unit_code']} berhasil diperbarui.");
        } else {
            $newId = $db->insert(
                'INSERT INTO units (unit_code, building_name, floor, unit_type, area_sqm, status, tenant_user_id, notes, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$old['unit_code'], $old['building_name'], $old['floor'], $old['unit_type'], $area, $old['status'], $tenantId, $old['notes'], $ts, $ts]
            );
            Logger::log('create', 'units', $newId, "Menambahkan unit baru {$old['unit_code']}.");
            flash('success', "Unit {$old['unit_code']} berhasil ditambahkan.");
        }
        redirect(url('units'));
    }
}

$pageTitle = $isEdit ? 'Edit Unit Properti' : 'Tambah Unit Properti';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2><?= e($pageTitle) ?></h2>
        <p class="page-subtitle">Lengkapi informasi identitas unit dan penghuni (tenant) yang menempati.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline btn-sm" href="<?= e(url('units')) ?>">&larr; Kembali</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error"><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<div class="card">
    <div class="card-header"><h3>Data Unit</h3></div>
    <div class="card-body">
        <form method="post" action="<?= e(url('unit_form', $isEdit ? ['id' => $id] : [])) ?>">
            <?= CSRF::field() ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label class="form-label">Kode Unit <span class="req">*</span></label>
                    <input type="text" name="unit_code" class="form-control" value="<?= e($old['unit_code']) ?>" placeholder="Contoh: TWR-A-601" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Gedung / Tower <span class="req">*</span></label>
                    <input type="text" name="building_name" class="form-control" value="<?= e($old['building_name']) ?>" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Lantai <span class="req">*</span></label>
                    <input type="text" name="floor" class="form-control" value="<?= e($old['floor']) ?>" placeholder="Contoh: Lantai 6" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Tipe Unit <span class="req">*</span></label>
                    <select name="unit_type" class="form-control" required>
                        <?php foreach (['Studio', 'Apartemen 1BR', 'Apartemen 2BR', 'Apartemen 3BR', 'Office Suite', 'Retail / Kios'] as $t): ?>
                            <option value="<?= e($t) ?>" <?= $old['unit_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Luas Area (m&sup2;)</label>
                    <input type="number" step="0.5" min="0" name="area_sqm" class="form-control" value="<?= e($old['area_sqm']) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label">Status Hunian <span class="req">*</span></label>
                    <select name="status" class="form-control" required>
                        <option value="occupied" <?= $old['status'] === 'occupied' ? 'selected' : '' ?>>Terisi (Occupied)</option>
                        <option value="vacant" <?= $old['status'] === 'vacant' ? 'selected' : '' ?>>Kosong (Vacant)</option>
                        <option value="maintenance" <?= $old['status'] === 'maintenance' ? 'selected' : '' ?>>Perbaikan (Maintenance)</option>
                    </select>
                </div>
                <div class="form-group full-span">
                    <label class="form-label">Penghuni (Tenant Terhubung)</label>
                    <select name="tenant_user_id" class="form-control">
                        <option value="0">-- Tidak Ada / Kosong --</option>
                        <?php foreach ($tenants as $tn): ?>
                            <option value="<?= (int) $tn['id'] ?>" <?= $old['tenant_user_id'] === (int) $tn['id'] ? 'selected' : '' ?>>
                                <?= e($tn['full_name']) ?> (<?= e($tn['email']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group full-span">
                    <label class="form-label">Catatan Fasilitas / Keterangan</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($old['notes']) ?></textarea>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Tambah Unit' ?></button>
                <a class="btn btn-outline" href="<?= e(url('units')) ?>">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
