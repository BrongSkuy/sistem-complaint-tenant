<?php
declare(strict_types=1);

$activePage = '';
$pageTitle = '403 — Akses Ditolak';
$u = Auth::user();
require __DIR__ . '/header.php';
?>
<div class="empty-state-card">
    <h1>403</h1>
    <h2 style="margin:0 0 10px;">Akses Ditolak oleh Kebijakan RBAC</h2>
    <p class="text-muted" style="margin-bottom:18px;">
        Akun Anda (<strong><?= e($u['full_name'] ?? 'Guest') ?></strong> &middot; Role: <strong><?= e($u['role_name'] ?? '-') ?></strong>)
        tidak memiliki hak akses <code style="background:#f1f5f9;padding:2px 6px;border-radius:4px;color:#b91c1c;"><?= e($requiredPermission ?? 'restricted') ?></code>
        untuk membuka halaman atau menjalankan tindakan ini.
    </p>
    <p class="text-muted" style="font-size:12.5px;margin-bottom:22px;">
        Percobaan akses ini telah dicatat otomatis ke dalam <strong>Audit Trail</strong>. Hubungi Super Admin untuk menyesuaikan izin pada menu <em>Role &amp; Matriks RBAC</em>.
    </p>
    <a class="btn btn-primary" href="<?= e(url('dashboard')) ?>">Kembali ke Dashboard</a>
</div>
<?php require __DIR__ . '/footer.php'; ?>
