<?php
declare(strict_types=1);

// =========================================================================
// TenantCare — Sistem Informasi Complaint Tenant (Front-Controller Router)
// Mendukung XAMPP Lokal (MySQL PDO) & Vercel Serverless (Turso HTTP API)
// =========================================================================

$appConfig = require __DIR__ . '/config/app.php';
date_default_timezone_set((string) ($appConfig['timezone'] ?? 'Asia/Jakarta'));

if (!empty($appConfig['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED);
    ini_set('display_errors', '0');
}

// Security Headers
header_remove('X-Powered-By');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob:; connect-src 'self' https://cdn.jsdelivr.net; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");

// Muat Core Engine
require_once __DIR__ . '/core/Helpers.php';
require_once __DIR__ . '/core/Database.php';
require_once __DIR__ . '/core/DbSessionHandler.php';
require_once __DIR__ . '/core/CSRF.php';
require_once __DIR__ . '/core/Logger.php';
require_once __DIR__ . '/core/RBAC.php';
require_once __DIR__ . '/core/Auth.php';

try {
    // Inisialisasi sesi berbasis database (stabil di Vercel & XAMPP)
    Auth::initSession($appConfig);

    $page = trim((string) ($_GET['page'] ?? ''));
    if ($page === '') {
        $page = defaultHomePage();
    }

    // Peta rute aplikasi
    $routes = [
        // Autentikasi & Profil
        'login'               => __DIR__ . '/modules/auth/login.php',
        'logout'              => __DIR__ . '/modules/auth/logout.php',
        'profile'             => __DIR__ . '/modules/auth/profile.php',

        // Dashboard
        'dashboard'           => __DIR__ . '/modules/dashboard/index.php',

        // Media Bukti Keluhan
        'media'               => __DIR__ . '/modules/media/serve.php',

        // CRUD 1: Tiket Complaint
        'complaints'          => __DIR__ . '/modules/complaints/index.php',
        'complaint_create'    => __DIR__ . '/modules/complaints/create.php',
        'complaint_detail'    => __DIR__ . '/modules/complaints/detail.php',
        'complaint_edit'      => __DIR__ . '/modules/complaints/edit.php',
        'complaint_delete'    => __DIR__ . '/modules/complaints/delete.php',

        // CRUD 2: Unit Properti
        'units'               => __DIR__ . '/modules/units/index.php',
        'unit_form'           => __DIR__ . '/modules/units/form.php',
        'unit_delete'         => __DIR__ . '/modules/units/delete.php',

        // CRUD 3: Kategori Keluhan & SLA
        'categories'          => __DIR__ . '/modules/categories/index.php',
        'category_form'       => __DIR__ . '/modules/categories/form.php',
        'category_delete'     => __DIR__ . '/modules/categories/delete.php',

        // CRUD 4: Manajemen Pengguna
        'users'               => __DIR__ . '/modules/users/index.php',
        'user_form'           => __DIR__ . '/modules/users/form.php',
        'user_delete'         => __DIR__ . '/modules/users/delete.php',

        // CRUD 5: Manajemen Role & Matriks RBAC
        'roles'               => __DIR__ . '/modules/roles/index.php',
        'role_form'           => __DIR__ . '/modules/roles/form.php',
        'role_delete'         => __DIR__ . '/modules/roles/delete.php',
        'role_permissions'    => __DIR__ . '/modules/roles/permissions.php',

        // CRUD 6: Pengumuman & Jadwal Maintenance
        'announcements'       => __DIR__ . '/modules/announcements/index.php',
        'announcement_form'   => __DIR__ . '/modules/announcements/form.php',
        'announcement_delete' => __DIR__ . '/modules/announcements/delete.php',

        // Laporan & Audit Trail
        'reports'             => __DIR__ . '/modules/reports/index.php',
        'activity_logs'       => __DIR__ . '/modules/reports/activity_logs.php',
    ];

    if (!isset($routes[$page]) || !is_file($routes[$page])) {
        http_response_code(404);
        $pageTitle = '404 — Halaman Tidak Ditemukan';
        $activePage = '';
        if (Auth::check()) {
            require __DIR__ . '/views/layouts/header.php';
            echo '<div class="empty-state-card"><h1>404</h1><p>Halaman yang Anda cari tidak ditemukan.</p><a class="btn btn-primary" href="' . e(defaultHomeUrl()) . '">Kembali ke Beranda</a></div>';
            require __DIR__ . '/views/layouts/footer.php';
        } else {
            echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 — Halaman Tidak Ditemukan</title><link rel="stylesheet" href="' . e(asset('css/style.css')) . '"></head><body style="display:flex;align-items:center;justify-content:center;min-height:100vh;padding:24px;"><div class="empty-state-card" style="max-width:460px;width:100%;"><h1>404</h1><p>Halaman yang Anda cari tidak ditemukan.</p><a class="btn btn-primary" href="' . e(url('login')) . '">Kembali ke Halaman Login</a></div></body></html>';
        }
        exit;
    }

    $activePage = $page;
    require $routes[$page];
} catch (Throwable $ex) {
    http_response_code(500);
    $debug = !empty($appConfig['debug']);
    $isLocalLoopback = getenv('VERCEL') !== '1'
        && ($_SERVER['VERCEL'] ?? '') !== '1'
        && empty($_SERVER['HTTP_X_FORWARDED_FOR'])
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kesalahan Sistem — TenantCare</title>'
        . '<style>body{font-family:system-ui,-apple-system,sans-serif;background:#f8fafc;color:#0f172a;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:24px;}'
        . '.box{background:#fff;border:1px solid #e2e8f0;border-radius:14px;max-width:620px;width:100%;padding:28px 32px;box-shadow:0 8px 24px rgba(15,23,42,.06);}'
        . 'h1{margin:0 0 8px;font-size:20px;color:#b91c1c;}p{margin:0 0 14px;color:#475569;line-height:1.6;}'
        . 'pre{background:#0f172a;color:#e2e8f0;padding:14px;border-radius:8px;overflow:auto;font-size:12px;}</style></head><body><div class="box">'
        . '<h1>Terjadi Kesalahan Koneksi / Sistem</h1>'
        . '<p>Pastikan layanan database (MySQL XAMPP atau Turso Environment Variables) sudah aktif dan skema database telah diimpor.</p>';
    if ($debug || PHP_SAPI === 'cli' || $isLocalLoopback) {
        echo '<pre>' . htmlspecialchars($ex->getMessage() . "\n" . $ex->getFile() . ':' . $ex->getLine(), ENT_QUOTES, 'UTF-8') . '</pre>';
    }
    echo '</div></body></html>';
}
