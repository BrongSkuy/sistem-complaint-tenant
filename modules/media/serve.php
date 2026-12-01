<?php
declare(strict_types=1);

RBAC::requireAnyPermission(['complaints.view_all', 'complaints.view_own']);
$db = Database::getInstance();
$user = Auth::user();
$canViewAll = can('complaints.view_all');
// Lepaskan lock session lebih awal agar pemuatan banyak gambar paralel tidak saling menunggu
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

$meta = $db->fetchOne(
    'SELECT m.id, m.mime_type, m.original_name, c.tenant_id, c.assigned_to
     FROM complaint_media m
     INNER JOIN complaints c ON c.id = m.complaint_id
     WHERE m.id = ?
     LIMIT 1',
    [$id]
);

if (!$meta) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

$hasAccess = $canViewAll
    || ((int) $meta['tenant_id'] === (int) $user['id'])
    || ((int) ($meta['assigned_to'] ?? 0) === (int) $user['id']);

if (!$hasAccess) {
    http_response_code(403);
    exit('Akses media ditolak.');
}

$rawData = $db->fetchColumn('SELECT file_data FROM complaint_media WHERE id = ? LIMIT 1', [$id]);
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
$mime = in_array((string) $meta['mime_type'], $allowedMimes, true)
    ? (string) $meta['mime_type']
    : 'application/octet-stream';

$bytes = is_string($rawData) ? base64_decode($rawData, true) : false;
if ($bytes === false) {
    http_response_code(500);
    exit('Data media rusak.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
header('Content-Disposition: inline; filename="' . basename((string) $meta['original_name']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
echo $bytes;
exit;
