<?php
declare(strict_types=1);

RBAC::requirePermission('reports.view');

$db = Database::getInstance();
$defaultFrom = date('Y-m-01', strtotime('-2 months'));
$defaultTo   = date('Y-m-d');
$rawFrom  = trim((string) ($_GET['from'] ?? ''));
$rawTo    = trim((string) ($_GET['to'] ?? ''));
$dateFrom = isValidDateYmd($rawFrom) ? $rawFrom : $defaultFrom;
$dateTo   = isValidDateYmd($rawTo) ? $rawTo : $defaultTo;
if ($dateTo < $dateFrom) {
    $dateTo = $dateFrom;
}
$status   = trim((string) ($_GET['status'] ?? ''));
if ($status !== '' && !in_array($status, ['open', 'assigned', 'in_progress', 'resolved', 'closed', 'rejected'], true)) {
    $status = '';
}
$isFiltered = ($dateFrom !== $defaultFrom) || ($dateTo !== $defaultTo) || ($status !== '');

$where = ['c.created_at >= ?', 'c.created_at <= ?'];
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];

if ($status !== '') {
    $where[] = 'c.status = ?';
    $params[] = $status;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$rows = $db->query(
    "SELECT c.ticket_number, c.title, c.priority, c.status, c.rating, c.due_at, c.resolved_at, c.created_at,
            u.unit_code, cat.name AS category_name, t.full_name AS tenant_name, tech.full_name AS tech_name
     FROM complaints c
     INNER JOIN units u ON u.id = c.unit_id
     INNER JOIN complaint_categories cat ON cat.id = c.category_id
     INNER JOIN users t ON t.id = c.tenant_id
     LEFT JOIN users tech ON tech.id = c.assigned_to
     {$whereSql}
     ORDER BY c.created_at DESC",
    $params
);

// Export CSV jika diminta
if (($_GET['export'] ?? '') === 'csv') {
    RBAC::requirePermission('reports.export');
    Logger::log('export', 'reports', null, "Mengekspor laporan CSV complaint periode {$dateFrom} s/d {$dateTo}.");
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Laporan_Complaint_Tenant_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    $csvSafe = static function ($val): string {
        $s = (string) ($val ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    };
    fputcsv($out, ['Nomor Tiket', 'Tanggal Lapor', 'Unit', 'Kategori', 'Pelapor', 'Teknisi', 'Judul Keluhan', 'Prioritas', 'Status', 'Batas SLA', 'Waktu Selesai', 'Rating'], ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_map($csvSafe, [
            $r['ticket_number'],
            $r['created_at'],
            $r['unit_code'],
            $r['category_name'],
            $r['tenant_name'],
            $r['tech_name'] ?? '-',
            $r['title'],
            priorityLabel((string) $r['priority']),
            complaintStatusLabel((string) $r['status']),
            $r['due_at'] ?? '-',
            $r['resolved_at'] ?? '-',
            $r['rating'] ?? '-',
        ]), ',', '"', '');
    }
    fclose($out);
    exit;
}

// Ringkasan KPI Laporan
$total = count($rows);
$completed = 0;
$slaMet = 0;
$ratingSum = 0;
$ratingCnt = 0;
$byCategory = [];

foreach ($rows as $r) {
    $cat = (string) $r['category_name'];
    $byCategory[$cat] = ($byCategory[$cat] ?? 0) + 1;
    if (in_array($r['status'], ['resolved', 'closed'], true)) {
        $completed++;
        if (!empty($r['resolved_at']) && !empty($r['due_at']) && strtotime((string) $r['resolved_at']) <= strtotime((string) $r['due_at'])) {
            $slaMet++;
        }
    }
    if (!empty($r['rating'])) {
        $ratingSum += (int) $r['rating'];
        $ratingCnt++;
    }
}
$slaRate = $completed > 0 ? round(($slaMet / $completed) * 100, 1) : 0.0;
$avgRating = $ratingCnt > 0 ? round($ratingSum / $ratingCnt, 1) : 0.0;

$pageTitle = 'Laporan SLA & Rekapitulasi';
require dirname(__DIR__, 2) . '/views/layouts/header.php';
?>
<div class="page-header">
    <div>
        <h2>Laporan Rekapitulasi &amp; Kinerja SLA</h2>
        <p class="page-subtitle">Periode <?= e(formatDate($dateFrom)) ?> s/d <?= e(formatDate($dateTo)) ?> &middot; <?= e(appConfig('property_name')) ?></p>
    </div>
    <div class="page-actions no-print">
        <?php if (can('reports.export')): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('reports', ['from' => $dateFrom, 'to' => $dateTo, 'status' => $status, 'export' => 'csv'])) ?>">Export CSV</a>
            <button type="button" class="btn btn-primary btn-sm" data-print>Cetak / Simpan PDF</button>
        <?php endif; ?>
    </div>
</div>

<form class="filter-bar no-print" method="get" action="index.php">
    <input type="hidden" name="page" value="reports">
    <div class="filter-field">
        <label style="font-size:12px;font-weight:600;white-space:nowrap;" for="filterFrom">Dari:</label>
        <input type="date" id="filterFrom" name="from" class="form-control" aria-label="Tanggal mulai" value="<?= e($dateFrom) ?>">
    </div>
    <div class="filter-field">
        <label style="font-size:12px;font-weight:600;white-space:nowrap;" for="filterTo">Sampai:</label>
        <input type="date" id="filterTo" name="to" class="form-control" aria-label="Tanggal akhir" value="<?= e($dateTo) ?>">
    </div>
    <select name="status" class="form-control" aria-label="Filter status laporan">
        <option value="">Semua Status</option>
        <?php foreach (['open', 'assigned', 'in_progress', 'resolved', 'closed', 'rejected'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(complaintStatusLabel($st)) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-navy btn-sm">Terapkan</button>
    <?php if ($isFiltered): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('reports')) ?>">Reset</a>
    <?php endif; ?>
</form>

<div class="kpi-grid">
    <div class="kpi-card">
        <span class="kpi-label">Total Tiket Periode</span>
        <div class="kpi-value"><?= $total ?></div>
        <span class="kpi-foot">Seluruh laporan masuk</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Tiket Diselesaikan</span>
        <div class="kpi-value"><?= $completed ?></div>
        <span class="kpi-foot">Status Resolved &amp; Closed</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Kepatuhan SLA</span>
        <div class="kpi-value"><?= number_format($slaRate, 1) ?>%</div>
        <span class="kpi-foot"><?= $slaMet ?> dari <?= $completed ?> tepat waktu</span>
    </div>
    <div class="kpi-card">
        <span class="kpi-label">Rata-Rata Kepuasan</span>
        <div class="kpi-value"><?= $ratingCnt > 0 ? number_format($avgRating, 1) . ' / 5' : '—' ?></div>
        <span class="kpi-foot">Dari <?= $ratingCnt ?> ulasan tenant</span>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3>Rincian Tiket Complaint (<?= $total ?> data)</h3>
    </div>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No. Tiket</th>
                    <th>Tanggal</th>
                    <th>Unit &amp; Pelapor</th>
                    <th>Kategori &amp; Judul</th>
                    <th>Teknisi</th>
                    <th>Prioritas</th>
                    <th>Status</th>
                    <th>Rating</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="8" class="text-muted" style="text-align:center;padding:28px;">Tidak ada data pada rentang tanggal ini.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td><span class="ticket-code"><?= e($r['ticket_number']) ?></span></td>
                    <td><span class="cell-sub" style="white-space:nowrap;"><?= e(formatDate((string) $r['created_at'])) ?></span></td>
                    <td>
                        <span class="cell-title"><?= e($r['unit_code']) ?></span>
                        <span class="cell-sub"><?= e($r['tenant_name']) ?></span>
                    </td>
                    <td>
                        <span class="cell-title"><?= e($r['title']) ?></span>
                        <span class="cell-sub"><?= e($r['category_name']) ?></span>
                    </td>
                    <td><?= e($r['tech_name'] ?? '-') ?></td>
                    <td><?= priorityBadge((string) $r['priority']) ?></td>
                    <td><?= complaintStatusBadge((string) $r['status']) ?></td>
                    <td><?= $r['rating'] ? renderStars((int) $r['rating']) : '<span class="text-muted">-</span>' ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require dirname(__DIR__, 2) . '/views/layouts/footer.php'; ?>
