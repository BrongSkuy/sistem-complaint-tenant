<?php
declare(strict_types=1);

Auth::requireAuth();
$db = Database::getInstance();
$user = Auth::user();
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

$media = $db->fetchOne(
    'SELECT m.*, c.tenant_id, c.assigned_to
     FROM complaint_media m
     INNER JOIN complaints c ON c.id = m.complaint_id
     WHERE m.id = ?
     LIMIT 1',
    [$id]
);

if (!$media) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

$hasAccess = can('complaints.view_all')
    || ((int) $media['tenant_id'] === (int) $user['id'])
    || ((int) ($media['assigned_to'] ?? 0) === (int) $user['id']);

if (!$hasAccess) {
    http_response_code(403);
    exit('Akses media ditolak.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
$mime = in_array((string) $media['mime_type'], $allowedMimes, true)
    ? (string) $media['mime_type']
    : 'application/octet-stream';

$bytes = base64_decode((string) $media['file_data'], true);
if ($bytes === false) {
    http_response_code(500);
    exit('Data media rusak.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($bytes));
header('Content-Disposition: inline; filename="' . basename((string) $media['original_name']) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
echo $bytes;
exit;
