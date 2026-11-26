<?php
declare(strict_types=1);

$currentUser = Auth::user();
$flash = getFlash();
$dbDriver = Database::getInstance()->driverName();
$pageTitle = $pageTitle ?? appConfig('name');
$activePage = $activePage ?? 'dashboard';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — <?= e(appConfig('name')) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 36 36'%3E%3Crect width='36' height='36' rx='9' fill='%230f766e'/%3E%3Ctext x='50%25' y='55%25' dominant-baseline='middle' text-anchor='middle' fill='white' font-family='sans-serif' font-weight='800' font-size='15'%3ETC%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="main-wrap">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="hamburger-btn" id="sidebarToggle" aria-label="Buka menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-right">
                <span class="db-pill" title="Driver database aktif">
                    <span class="dot"></span>
                    <?= $dbDriver === 'turso' ? 'Turso Cloud' : 'MySQL Local' ?>
                </span>
                <?php if ($currentUser): ?>
                    <?= roleBadge((string) $currentUser['role_slug'], (string) $currentUser['role_name']) ?>
                <?php endif; ?>
                <?php if (can('complaints.create') && $activePage !== 'complaint_create'): ?>
                    <a class="btn btn-primary btn-sm topbar-cta" href="<?= e(url('complaint_create')) ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Buat Keluhan
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="alert-close" aria-label="Tutup">&times;</button>
                </div>
            <?php endif; ?>
