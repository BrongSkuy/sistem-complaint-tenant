<?php
declare(strict_types=1);

if (Auth::check()) {
    redirect(url('dashboard'));
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $res = Auth::attempt($identifier, $password);
    if ($res['ok']) {
        flash('success', 'Selamat datang kembali, ' . $res['user']['full_name'] . '!');
        redirect(url('dashboard'));
    }
    $error = $res['error'];
}

$flash = getFlash();
$dbDriver = Database::getInstance()->driverName();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — <?= e(appConfig('name')) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 36 36'%3E%3Crect width='36' height='36' rx='9' fill='%230f766e'/%3E%3Ctext x='50%25' y='55%25' dominant-baseline='middle' text-anchor='middle' fill='white' font-family='sans-serif' font-weight='800' font-size='15'%3ETC%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<div class="login-shell">
    <section class="login-showcase">
        <div class="sidebar-brand" style="padding:0;border:none;height:auto;">
            <div class="brand-mark">TC</div>
            <div class="brand-text">
                <span class="brand-name" style="font-size:18px;"><?= e(appConfig('name')) ?></span>
                <span class="brand-sub"><?= e(appConfig('property_name')) ?></span>
            </div>
        </div>

        <div class="showcase-hero">
            <span class="showcase-tag">Sistem Informasi Complaint Tenant &middot; RBAC Dinamis</span>
            <h1>Kelola Keluhan Penghuni Lebih Cepat, Terukur, dan Transparan.</h1>
            <p>Platform terpadu pelaporan kerusakan unit, pemantauan target SLA, penugasan teknisi lapangan, bukti foto perbaikan, serta pengelolaan hak akses berbasis peran (RBAC).</p>

            <div class="showcase-features">
                <div class="showcase-feat">
                    <strong>6 Modul CRUD Terintegrasi</strong>
                    <span>Tiket Complaint, Unit Properti, Kategori &amp; SLA, User, Role &amp; RBAC, serta Pengumuman Gedung.</span>
                </div>
                <div class="showcase-feat">
                    <strong>Role-Based Access Control (RBAC) Real-Time</strong>
                    <span>4 Role bawaan + pembuatan role kustom dan matriks izin granular berbasis database.</span>
                </div>
                <div class="showcase-feat">
                    <strong>Arsitektur Dual-Driver (Turso Cloud &amp; MySQL)</strong>
                    <span>Engine aktif saat ini: <strong style="display:inline;color:#5eead4;"><?= $dbDriver === 'turso' ? 'Turso Serverless (Vercel)' : 'MySQL Local (XAMPP)' ?></strong>.</span>
                </div>
            </div>
        </div>

        <div style="font-size:12px;color:#94a3b8;">
            UAS Pemrograman Web II &middot; Universitas Pamulang &middot; Muhammad Faiz Rabbani (231011402539 &middot; 07TPLE001)
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <h2>Masuk ke Portal</h2>
            <p class="sub">Gunakan akun terdaftar atau pilih salah satu akun demo di bawah.</p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>">
                    <span><?= e($flash['message']) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-error">
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login')) ?>" autocomplete="on">
                <?= CSRF::field() ?>
                <div class="form-group">
                    <label class="form-label" for="loginIdentifier">Email atau Username <span class="req">*</span></label>
                    <input type="text" id="loginIdentifier" name="identifier" class="form-control" value="<?= e($identifier) ?>" placeholder="contoh: admin@tenantcare.id" required autofocus>
                </div>

                <div class="form-group">
                    <label class="form-label" for="loginPassword">Password <span class="req">*</span></label>
                    <input type="password" id="loginPassword" name="password" class="form-control" placeholder="Masukkan password" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;padding:11px 16px;font-size:14px;">
                    Masuk Sekarang
                </button>
            </form>

            <div class="demo-box">
                <div class="demo-box-title">Akun Demo Cepat (Klik untuk Isi Otomatis)</div>
                <div class="demo-grid">
                    <button type="button" class="demo-btn" data-demo-email="admin@tenantcare.id" data-demo-pass="Admin123!">
                        <strong>Super Admin</strong>
                        <span>admin@tenantcare.id</span>
                    </button>
                    <button type="button" class="demo-btn" data-demo-email="manager@tenantcare.id" data-demo-pass="Manager123!">
                        <strong>Building Manager</strong>
                        <span>manager@tenantcare.id</span>
                    </button>
                    <button type="button" class="demo-btn" data-demo-email="teknisi@tenantcare.id" data-demo-pass="Teknisi123!">
                        <strong>Teknisi</strong>
                        <span>teknisi@tenantcare.id</span>
                    </button>
                    <button type="button" class="demo-btn" data-demo-email="tenant@tenantcare.id" data-demo-pass="Tenant123!">
                        <strong>Tenant (Penghuni)</strong>
                        <span>tenant@tenantcare.id</span>
                    </button>
                </div>
            </div>
        </div>
    </section>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
