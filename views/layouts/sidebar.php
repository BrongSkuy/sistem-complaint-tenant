<?php
declare(strict_types=1);

$u = Auth::user();
$isPage = static function (array $pages) use ($activePage): string {
    return in_array($activePage, $pages, true) ? 'active' : '';
};
$ariaCurrent = static function (array $pages) use ($activePage): string {
    return in_array($activePage, $pages, true) ? ' aria-current="page"' : '';
};
?>
<aside class="sidebar" id="appSidebar" aria-label="Navigasi utama">
    <div class="sidebar-brand">
        <div class="brand-mark">TC</div>
        <div class="brand-text">
            <span class="brand-name"><?= e(appConfig('name')) ?></span>
            <span class="brand-sub">Complaint Tenant Portal</span>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section-label">Utama</div>
        <?php if (can('dashboard.view')): ?>
            <a class="nav-link <?= $isPage(['dashboard']) ?>" href="<?= e(url('dashboard')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                Dashboard
            </a>
        <?php endif; ?>

        <?php if (canAny(['complaints.view_all', 'complaints.view_own'])): ?>
            <a class="nav-link <?= $isPage(['complaints', 'complaint_create', 'complaint_detail', 'complaint_edit']) ?>" href="<?= e(url('complaints')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                Tiket Complaint
            </a>
        <?php endif; ?>

        <?php if (can('announcements.view')): ?>
            <a class="nav-link <?= $isPage(['announcements', 'announcement_form']) ?>" href="<?= e(url('announcements')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 11l18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>
                Pengumuman Gedung
            </a>
        <?php endif; ?>

        <?php if (canAny(['units.view', 'categories.view'])): ?>
            <div class="nav-section-label">Master Data</div>
            <?php if (can('units.view')): ?>
                <a class="nav-link <?= $isPage(['units', 'unit_form']) ?>" href="<?= e(url('units')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9h1"/><path d="M9 13h1"/><path d="M9 17h1"/></svg>
                    Unit Properti
                </a>
            <?php endif; ?>
            <?php if (can('categories.view')): ?>
                <a class="nav-link <?= $isPage(['categories', 'category_form']) ?>" href="<?= e(url('categories')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                    Kategori &amp; SLA
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (canAny(['users.view', 'roles.view'])): ?>
            <div class="nav-section-label">Administrasi &amp; RBAC</div>
            <?php if (can('users.view')): ?>
                <a class="nav-link <?= $isPage(['users', 'user_form']) ?>" href="<?= e(url('users')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    Manajemen User
                </a>
            <?php endif; ?>
            <?php if (can('roles.view')): ?>
                <a class="nav-link <?= $isPage(['roles', 'role_form', 'role_permissions']) ?>" href="<?= e(url('roles')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
                    Role &amp; Matriks RBAC
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (canAny(['reports.view', 'activity_logs.view'])): ?>
            <div class="nav-section-label">Laporan &amp; Audit</div>
            <?php if (can('reports.view')): ?>
                <a class="nav-link <?= $isPage(['reports']) ?>" href="<?= e(url('reports')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                    Laporan SLA
                </a>
            <?php endif; ?>
            <?php if (can('activity_logs.view')): ?>
                <a class="nav-link <?= $isPage(['activity_logs']) ?>" href="<?= e(url('activity_logs')) ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    Audit Trail
                </a>
            <?php endif; ?>
        <?php endif; ?>
    </nav>

    <?php if ($u): ?>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="user-avatar"><?= e(userInitials((string) $u['full_name'])) ?></div>
            <div class="user-meta">
                <div class="user-name"><?= e($u['full_name']) ?></div>
                <div class="user-role"><?= e($u['role_name']) ?></div>
            </div>
        </div>
        <div class="sidebar-actions">
            <a href="<?= e(url('profile')) ?>" class="<?= $isPage(['profile']) ?>"<?= $ariaCurrent(['profile']) ?>>Profil</a>
            <form method="post" action="<?= e(url('logout')) ?>" class="logout-form">
                <?= CSRF::field() ?>
                <button type="submit" class="logout-link">Keluar</button>
            </form>
        </div>
    </div>
    <?php endif; ?>
</aside>
