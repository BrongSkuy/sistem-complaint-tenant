<?php
declare(strict_types=1);

if (Auth::check()) {
    redirect(defaultHomeUrl());
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    CSRF::requireValid();
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $res = Auth::attempt($identifier, $password);
    if ($res['ok']) {
        flash('success', 'Selamat datang kembali, ' . $res['user']['full_name'] . '.');
        redirect(defaultHomeUrl());
    }
    $error = $res['error'];
}

$flash = getFlash();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — <?= e(appConfig('name')) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 36 36'%3E%3Crect width='36' height='36' rx='9' fill='%230f172a'/%3E%3Ctext x='50%25' y='55%25' dominant-baseline='middle' text-anchor='middle' fill='white' font-family='sans-serif' font-weight='700' font-size='14'%3ETC%3C/text%3E%3C/svg%3E">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<div class="login-shell">
    <section class="login-showcase">
        <div class="sidebar-brand" style="padding:0;border:none;height:auto;">
            <div class="brand-mark">TC</div>
            <div class="brand-text">
                <span class="brand-name" style="font-size:17px;"><?= e(appConfig('name')) ?></span>
                <span class="brand-sub"><?= e(appConfig('property_name')) ?></span>
            </div>
        </div>

        <div class="showcase-hero">
            <span class="showcase-eyebrow">Portal Layanan Penghuni &amp; Building Management</span>
            <h1>Pengelolaan Keluhan Tenant yang Terstruktur dan Terukur.</h1>
            <p>Satu kanal terpusat bagi penghuni, manajer gedung, dan tim engineering untuk melaporkan gangguan unit, memantau target penyelesaian SLA, serta mendokumentasikan perbaikan lapangan.</p>

            <ul class="showcase-list">
                <li>
                    <div>
                        <strong>Pelaporan &amp; Dokumentasi Unit</strong>
                        <span>Pengajuan keluhan dilengkapi nomor tiket otomatis dan lampiran foto kondisi awal.</span>
                    </div>
                    <span class="num">01</span>
                </li>
                <li>
                    <div>
                        <strong>Penugasan Teknisi &amp; Kontrol SLA</strong>
                        <span>Alur verifikasi, penugasan lapangan, pembaruan progres, dan bukti penyelesaian.</span>
                    </div>
                    <span class="num">02</span>
                </li>
                <li>
                    <div>
                        <strong>Tata Kelola Hak Akses Berbasis Peran</strong>
                        <span>Pengaturan izin per peran dan rekam jejak audit yang transparan di setiap modul.</span>
                    </div>
                    <span class="num">03</span>
                </li>
            </ul>
        </div>

        <div style="font-size:12px;color:#64748b;">
            <?= e(appConfig('property_name')) ?> &middot; Sistem Informasi Complaint Tenant
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <h2>Masuk ke Portal</h2>
            <p class="sub">Masukkan akun terdaftar atau pilih akun demo untuk mencoba peran tertentu.</p>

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
                    <input type="text" id="loginIdentifier" name="identifier" class="form-control" value="<?= e($identifier) ?>" placeholder="nama@tenantcare.id" required autofocus>
                </div>

                <div class="form-group">
                    <label class="form-label" for="loginPassword">Password <span class="req">*</span></label>
                    <div class="password-wrap">
                        <input type="password" id="loginPassword" name="password" class="form-control" placeholder="Masukkan password" required>
                        <button type="button" class="password-toggle" data-password-toggle="loginPassword" aria-label="Tampilkan password" aria-pressed="false" title="Tampilkan password">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%;padding:12px 16px;font-size:14px;">
                    Masuk
                </button>
            </form>

            <div class="demo-box">
                <div class="demo-box-title">Akun Demo Pengujian (Klik untuk Isi Otomatis)</div>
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
