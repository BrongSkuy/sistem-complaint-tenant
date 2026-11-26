<?php
declare(strict_types=1);

RBAC::requirePermission('dashboard.view');

$db = Database::getInstance();
$user = Auth::user();
$canViewAll = can('complaints.view_all');

// Filter cakupan data sesuai role & permission
$scopeWhere = '';
$scopeParams = [];
if (!$canViewAll) {
    $scopeWhere = 'WHERE (c.tenant_id = ? OR c.assigned_to = ?)';
    $scopeParams = [(int) $user['id'], (int) $user['id']];
}

$ratingSql = $scopeWhere === ''
    ? 'SELECT AVG(rating) AS avg_rating, COUNT(rating) AS rated_cnt FROM complaints WHERE rating IS NOT NULL'
    : "SELECT AVG(c.rating) AS avg_rating, COUNT(c.rating) AS rated_cnt FROM complaints c {$scopeWhere} AND c.rating IS NOT NULL";

// Gabungkan seluruh 8 query dashboard ke dalam 1 HTTP pipeline round-trip (optimal untuk Turso & MySQL)
[$statusRows, $ratingRows, $catRows, $recentComplaints, $announcements, $unitCntRows, $userCntRows, $roleCntRows] = $db->queryBatch([
    ['sql' => "SELECT c.status, COUNT(*) AS total FROM complaints c {$scopeWhere} GROUP BY c.status", 'params' => $scopeParams],
    ['sql' => $ratingSql, 'params' => $scopeParams],
    [
        'sql'    => "SELECT cat.name, COUNT(c.id) AS total
                     FROM complaint_categories cat
                     LEFT JOIN complaints c ON c.category_id = cat.id " . ($canViewAll ? '' : 'AND (c.tenant_id = ? OR c.assigned_to = ?)') . "
                     GROUP BY cat.id, cat.name
                     ORDER BY total DESC, cat.name ASC",
        'params' => $canViewAll ? [] : [(int) $user['id'], (int) $user['id']],
    ],
    [
        'sql'    => "SELECT c.id, c.ticket_number, c.title, c.priority, c.status, c.due_at, c.created_at,
                            u.unit_code, cat.name AS category_name, t.full_name AS tenant_name, tech.full_name AS tech_name
                     FROM complaints c
                     INNER JOIN units u ON u.id = c.unit_id
                     INNER JOIN complaint_categories cat ON cat.id = c.category_id
                     INNER JOIN users t ON t.id = c.tenant_id
                     LEFT JOIN users tech ON tech.id = c.assigned_to
                     {$scopeWhere}
                     ORDER BY c.created_at DESC
                     LIMIT 6",
        'params' => $scopeParams,
    ],
    [
        'sql'    => 'SELECT a.*, u.full_name AS creator_name
                     FROM announcements a
                     LEFT JOIN users u ON u.id = a.created_by
                     WHERE a.is_published = 1
                     ORDER BY a.start_date DESC, a.id DESC
                     LIMIT 4',
        'params' => [],
    ],
    ['sql' => 'SELECT COUNT(*) AS cnt FROM units', 'params' => []],
    ['sql' => 'SELECT COUNT(*) AS cnt FROM users WHERE is_active = 1', 'params' => []],
    ['sql' => 'SELECT COUNT(*) AS cnt FROM roles', 'params' => []],
]);

$counts = [
    'open'        => 0,
    'assigned'    => 0,
    'in_progress' => 0,
    'resolved'    => 0,
    'closed'      => 0,
    'rejected'    => 0,
];
$totalComplaints = 0;
foreach ($statusRows as $sr) {
    $st = (string) $sr['status'];
    $val = (int) $sr['total'];
    if (isset($counts[$st])) {
        $counts[$st] = $val;
    }
    $totalComplaints += $val;
}

$activeOpen = $counts['open'] + $counts['assigned'] + $counts['in_progress'];
$doneCount = $counts['resolved'] + $counts['closed'];

$ratingRow = $ratingRows[0] ?? null;
$avgRating = $ratingRow && $ratingRow['avg_rating'] !== null ? round((float) $ratingRow['avg_rating'], 1) : 0.0;
$ratedCnt = (int) ($ratingRow['rated_cnt'] ?? 0);

$totalUnits = (int) ($unitCntRows[0]['cnt'] ?? 0);
$totalUsers = (int) ($userCntRows[0]['cnt'] ?? 0);
$totalRoles = (int) ($roleCntRows[0]['cnt'] ?? 0);

$pageTitle = 'Dashboard';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Selamat datang, <?= e($user['full_name']) ?></h2>
        <p class="page-subtitle">
            Ringkasan operasional layanan complaint tenant &middot; Role aktif: <strong><?= e($user['role_name']) ?></strong>
        </p>
    </div>
    <div class="page-actions">
        <?php if (can('roles.manage_permissions')): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('roles')) ?>">Kelola Matriks RBAC</a>
        <?php endif; ?>
        <?php if (can('reports.view')): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('reports')) ?>">Lihat Laporan SLA</a>
        <?php endif; ?>
        <?php if (can('complaints.create')): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('complaint_create')) ?>">+ Buat Tiket Keluhan</a>
        <?php endif; ?>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card kpi-navy">
        <div class="kpi-top">
            <span class="kpi-label">Total Tiket Complaint</span>
            <span class="kpi-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= $totalComplaints ?></div>
        <div class="kpi-foot"><?= $canViewAll ? "{$totalUnits} unit &middot; {$totalUsers} akun aktif &middot; {$totalRoles} role" : 'Total laporan pada akun/unit Anda' ?></div>
    </div>

    <div class="kpi-card kpi-amber">
        <div class="kpi-top">
            <span class="kpi-label">Aktif / Dalam Penanganan</span>
            <span class="kpi-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= $activeOpen ?></div>
        <div class="kpi-foot"><?= $counts['open'] ?> Open &middot; <?= $counts['assigned'] ?> Ditugaskan &middot; <?= $counts['in_progress'] ?> Dikerjakan</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Selesai &amp; Ditutup</span>
            <span class="kpi-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= $doneCount ?></div>
        <div class="kpi-foot"><?= $counts['resolved'] ?> menunggu konfirmasi &middot; <?= $counts['closed'] ?> ditutup</div>
    </div>

    <div class="kpi-card kpi-blue">
        <div class="kpi-top">
            <span class="kpi-label">Kepuasan Tenant</span>
            <span class="kpi-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= $ratedCnt > 0 ? number_format($avgRating, 1) . ' / 5' : '—' ?></div>
        <div class="kpi-foot">Dari <?= $ratedCnt ?> ulasan tiket selesai</div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h3>Distribusi Tiket per Status</h3>
        </div>
        <div class="card-body">
            <div class="chart-wrap">
                <canvas id="statusChart"></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Keluhan per Kategori</h3>
        </div>
        <div class="card-body">
            <div class="chart-wrap">
                <canvas id="categoryChart"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="grid-2-1">
    <div class="card">
        <div class="card-header">
            <h3>Tiket Complaint Terbaru</h3>
            <a class="btn btn-outline btn-xs" href="<?= e(url('complaints')) ?>">Lihat Semua &rarr;</a>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tiket</th>
                        <th>Unit &amp; Kategori</th>
                        <th>Prioritas</th>
                        <th>Status</th>
                        <th>SLA</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recentComplaints)): ?>
                    <tr><td colspan="5" class="text-muted" style="text-align:center;padding:28px;">Belum ada tiket keluhan.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentComplaints as $item): ?>
                    <tr>
                        <td>
                            <a class="ticket-code" href="<?= e(url('complaint_detail', ['id' => $item['id']])) ?>"><?= e($item['ticket_number']) ?></a>
                            <span class="cell-title"><?= e($item['title']) ?></span>
                            <span class="cell-sub">Pelapor: <?= e($item['tenant_name']) ?></span>
                        </td>
                        <td>
                            <span class="cell-title"><?= e($item['unit_code']) ?></span>
                            <span class="cell-sub"><?= e($item['category_name']) ?></span>
                        </td>
                        <td><?= priorityBadge((string) $item['priority']) ?></td>
                        <td><?= complaintStatusBadge((string) $item['status']) ?></td>
                        <td><?= slaBadge($item['due_at'] ? (string) $item['due_at'] : null, (string) $item['status']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Pengumuman Gedung</h3>
            <?php if (can('announcements.view')): ?>
                <a class="btn btn-outline btn-xs" href="<?= e(url('announcements')) ?>">Semua</a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (empty($announcements)): ?>
                <p class="text-muted mb-0">Belum ada pengumuman aktif.</p>
            <?php else: ?>
                <?php foreach ($announcements as $ann): ?>
                <div class="announce-item">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                        <?= announcementCatBadge((string) $ann['category']) ?>
                        <span class="text-muted" style="font-size:11.5px;"><?= e(formatDate((string) $ann['start_date'])) ?></span>
                    </div>
                    <div class="announce-title"><?= e($ann['title']) ?></div>
                    <p class="announce-body"><?= e(mb_strimwidth((string) $ann['content'], 0, 140, '...')) ?></p>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(function () {
    if (typeof Chart === 'undefined') return;

    const statusData = <?= json_encode([
        $counts['open'],
        $counts['assigned'],
        $counts['in_progress'],
        $counts['resolved'],
        $counts['closed'],
        $counts['rejected'],
    ]) ?>;

    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Open', 'Ditugaskan', 'Dikerjakan', 'Selesai', 'Ditutup', 'Ditolak'],
            datasets: [{
                data: statusData,
                backgroundColor: ['#d97706', '#2563eb', '#4f46e5', '#0d9488', '#475569', '#dc2626'],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: { position: 'right', labels: { boxWidth: 12, padding: 12, font: { size: 12 } } }
            }
        }
    });

    const catLabels = <?= json_encode(array_map(static fn($r) => (string) $r['name'], $catRows), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const catValues = <?= json_encode(array_map(static fn($r) => (int) $r['total'], $catRows), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    new Chart(document.getElementById('categoryChart'), {
        type: 'bar',
        data: {
            labels: catLabels,
            datasets: [{
                label: 'Jumlah Tiket',
                data: catValues,
                backgroundColor: '#0f766e',
                borderRadius: 6,
                maxBarThickness: 34
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: { beginAtZero: true, ticks: { stepSize: 1, precision: 0 }, grid: { color: '#f1f5f9' } },
                x: { grid: { display: false }, ticks: { font: { size: 11 } } }
            },
            plugins: { legend: { display: false } }
        }
    });
})();
</script>
<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
