<?php
declare(strict_types=1);

function appConfig(?string $key = null, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require dirname(__DIR__) . '/config/app.php';
    }
    if ($key === null) {
        return $cfg;
    }
    return $cfg[$key] ?? $default;
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function clientIp(): string
{
    $isVercel = getenv('VERCEL') === '1' || ($_SERVER['VERCEL'] ?? '') === '1';
    if ($isVercel) {
        $raw = (string) ($_SERVER['HTTP_X_VERCEL_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if (str_contains($raw, ',')) {
            $raw = trim(explode(',', $raw)[0]);
        }
        $valid = filter_var($raw, FILTER_VALIDATE_IP);
        if ($valid !== false) {
            return substr($valid, 0, 45);
        }
    }
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $validRemote = filter_var($remote, FILTER_VALIDATE_IP);
    return substr($validRemote !== false ? $validRemote : '0.0.0.0', 0, 45);
}

function isValidDateYmd(string $date): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }
    $dt = DateTime::createFromFormat('!Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function defaultHomePage(): string
{
    if (!Auth::check()) {
        return 'login';
    }
    if (can('dashboard.view')) {
        return 'dashboard';
    }
    if (canAny(['complaints.view_all', 'complaints.view_own'])) {
        return 'complaints';
    }
    if (can('announcements.view')) {
        return 'announcements';
    }
    if (can('units.view')) {
        return 'units';
    }
    return 'profile';
}

function defaultHomeUrl(): string
{
    return url(defaultHomePage());
}

function url(string $page, array $params = []): string
{
    $query = array_merge(['page' => $page], $params);
    return 'index.php?' . http_build_query($query);
}

function asset(string $path): string
{
    return 'assets/' . ltrim($path, '/');
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function getFlash(): ?array
{
    if (!isset($_SESSION['_flash'])) {
        return null;
    }
    $f = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $f;
}

function can(string $permission): bool
{
    return RBAC::hasPermission($permission);
}

function canAny(array $permissions): bool
{
    return RBAC::hasAnyPermission($permissions);
}

function formatDate(?string $dateStr): string
{
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

function formatDateTime(?string $dateStr): string
{
    if (!$dateStr) {
        return '-';
    }
    $ts = strtotime($dateStr);
    if ($ts === false) {
        return $dateStr;
    }
    return formatDate($dateStr) . ', ' . date('H:i', $ts) . ' WIB';
}

function complaintStatusLabel(string $status): string
{
    $map = [
        'open'        => 'Open',
        'assigned'    => 'Ditugaskan',
        'in_progress' => 'Dikerjakan',
        'resolved'    => 'Selesai',
        'closed'      => 'Ditutup',
        'rejected'    => 'Ditolak',
    ];
    return $map[$status] ?? ucfirst($status);
}

function complaintStatusBadge(string $status): string
{
    $cls = [
        'open'        => 'badge-amber',
        'assigned'    => 'badge-blue',
        'in_progress' => 'badge-indigo',
        'resolved'    => 'badge-teal',
        'closed'      => 'badge-slate',
        'rejected'    => 'badge-red',
    ][$status] ?? 'badge-slate';
    return '<span class="badge ' . $cls . '">' . e(complaintStatusLabel($status)) . '</span>';
}

function priorityLabel(string $priority): string
{
    $map = [
        'low'    => 'Rendah',
        'medium' => 'Sedang',
        'high'   => 'Tinggi',
        'urgent' => 'Mendesak',
    ];
    return $map[$priority] ?? ucfirst($priority);
}

function priorityBadge(string $priority): string
{
    $cls = [
        'low'    => 'badge-slate',
        'medium' => 'badge-blue',
        'high'   => 'badge-amber',
        'urgent' => 'badge-red',
    ][$priority] ?? 'badge-slate';
    return '<span class="badge ' . $cls . '">' . e(priorityLabel($priority)) . '</span>';
}

function unitStatusBadge(string $status): string
{
    $map = [
        'occupied'    => ['Terisi', 'badge-teal'],
        'vacant'      => ['Kosong', 'badge-slate'],
        'maintenance' => ['Perbaikan', 'badge-amber'],
    ];
    [$label, $cls] = $map[$status] ?? [ucfirst($status), 'badge-slate'];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

function announcementCatBadge(string $category): string
{
    $map = [
        'maintenance' => ['Maintenance', 'badge-amber'],
        'utilities'   => ['Utilitas', 'badge-blue'],
        'security'    => ['Keamanan', 'badge-red'],
        'general'     => ['Umum', 'badge-teal'],
    ];
    [$label, $cls] = $map[$category] ?? [ucfirst($category), 'badge-slate'];
    return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
}

function slaBadge(?string $dueAt, string $status, ?string $resolvedAt = null): string
{
    if ($status === 'rejected') {
        return '<span class="sla-chip sla-done">Ditolak</span>';
    }
    if (in_array($status, ['resolved', 'closed'], true)) {
        if ($dueAt && $resolvedAt) {
            $dueTs = strtotime($dueAt);
            $resTs = strtotime($resolvedAt);
            if ($dueTs !== false && $resTs !== false && $resTs > $dueTs) {
                return '<span class="sla-chip sla-overdue">Lewat SLA</span>';
            }
        }
        return '<span class="sla-chip sla-ok">Tercapai</span>';
    }
    if (!$dueAt) {
        return '<span class="text-muted">-</span>';
    }
    $diff = strtotime($dueAt) - time();
    if ($diff < 0) {
        $hours = max(1, (int) ceil(abs($diff) / 3600));
        return '<span class="sla-chip sla-overdue">Lewat ' . $hours . ' jam</span>';
    }
    $hours = max(1, (int) ceil($diff / 3600));
    if ($hours <= 4) {
        return '<span class="sla-chip sla-warn">Sisa ' . $hours . ' jam</span>';
    }
    return '<span class="sla-chip sla-ok">Sisa ' . $hours . ' jam</span>';
}

function generateTicketNumber(): string
{
    $db = Database::getInstance();
    $prefix = 'CMP-' . date('Ym') . '-';
    $last = $db->fetchColumn(
        'SELECT ticket_number FROM complaints WHERE ticket_number LIKE ? ORDER BY ticket_number DESC LIMIT 1',
        [$prefix . '%']
    );
    $seq = 1;
    if (is_string($last) && strlen($last) >= 4) {
        $seq = ((int) substr($last, -4)) + 1;
    }
    return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '_', $text);
    return trim((string) $text, '_');
}

function renderStars(?int $rating): string
{
    if (!$rating) {
        return '<span class="text-muted">Belum dinilai</span>';
    }
    $out = '<span class="stars" aria-label="Rating ' . $rating . ' dari 5">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= $i <= $rating ? '<span class="star-filled">&#9733;</span>' : '<span class="star-empty">&#9734;</span>';
    }
    $out .= ' <small>(' . $rating . '/5)</small></span>';
    return $out;
}

/**
 * Validasi & simpan gambar bukti keluhan ke tabel `complaint_media` sebagai Base64.
 * Mendukung XAMPP Lokal (MySQL) dan Vercel Serverless (Turso) secara identik.
 */
function saveComplaintMedia(array $file, int $complaintId, string $mediaType, int $userId): array
{
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'id' => null];
    }
    if (in_array($errCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return ['ok' => false, 'error' => 'Ukuran file terlalu besar. Maksimal 2 MB.'];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah file gambar (kode error: ' . $errCode . ').'];
    }

    $maxSize = (int) appConfig('max_upload_size', 2 * 1024 * 1024);
    if (($file['size'] ?? 0) > $maxSize) {
        return ['ok' => false, 'error' => 'Ukuran file terlalu besar. Maksimal 2 MB.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'File unggahan tidak valid.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpPath);
    $allowed = appConfig('allowed_mimes', []);
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Format file ditolak (' . $mime . '). Hanya menerima JPG, PNG, atau WEBP.'];
    }

    $rawBytes = file_get_contents($tmpPath);
    if ($rawBytes === false) {
        return ['ok' => false, 'error' => 'Gagal membaca konten file gambar.'];
    }

    // Kompresi otomatis jika ekstensi GD tersedia (dengan latar putih aman untuk PNG/WEBP transparan)
    if (function_exists('imagecreatefromstring') && strlen($rawBytes) > 250 * 1024) {
        $img = @imagecreatefromstring($rawBytes);
        if ($img !== false) {
            $w = imagesx($img);
            $h = imagesy($img);
            $maxW = 1280;
            $targetW = $w > $maxW ? $maxW : $w;
            $targetH = $w > $maxW ? max(1, (int) round($h * ($maxW / $w))) : $h;
            $canvas = imagecreatetruecolor($targetW, $targetH);
            if ($canvas !== false) {
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefill($canvas, 0, 0, $white);
                imagecopyresampled($canvas, $img, 0, 0, 0, 0, $targetW, $targetH, $w, $h);
                ob_start();
                imagejpeg($canvas, null, 82);
                $compressed = ob_get_clean();
                imagedestroy($canvas);
                if ($compressed !== false && strlen($compressed) < strlen($rawBytes)) {
                    $rawBytes = $compressed;
                    $mime = 'image/jpeg';
                }
            }
            imagedestroy($img);
        }
    }

    $base64 = base64_encode($rawBytes);
    $origName = substr(preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($file['name'] ?? 'evidence.' . $allowed[$mime])), 0, 120);

    $db = Database::getInstance();
    $mediaId = $db->insert(
        'INSERT INTO complaint_media (complaint_id, media_type, original_name, mime_type, file_size, file_data, uploaded_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$complaintId, $mediaType, $origName, $mime, strlen($rawBytes), $base64, $userId, now()]
    );

    return ['ok' => true, 'id' => $mediaId];
}

function paginateMeta(int $total, int $currentPage, int $perPage): array
{
    $totalPages = max(1, (int) ceil($total / max(1, $perPage)));
    $currentPage = max(1, min($currentPage, $totalPages));
    return [
        'total'       => $total,
        'per_page'    => $perPage,
        'current'     => $currentPage,
        'total_pages' => $totalPages,
        'offset'      => ($currentPage - 1) * $perPage,
    ];
}

function renderPagination(array $meta, string $page, array $extraParams = []): string
{
    if ($meta['total_pages'] <= 1) {
        return '';
    }
    $cleanExtra = array_filter($extraParams, static fn($v) => $v !== null && $v !== '');
    $html = '<nav class="pagination" aria-label="Navigasi halaman">';
    $html .= '<span class="pagination-info">Halaman ' . $meta['current'] . ' dari ' . $meta['total_pages'] . ' (' . $meta['total'] . ' data)</span>';
    $html .= '<div class="pagination-links">';

    if ($meta['current'] > 1) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e(url($page, array_merge($cleanExtra, ['p' => $meta['current'] - 1]))) . '">&laquo; Prev</a>';
    }
    $start = max(1, $meta['current'] - 2);
    $end = min($meta['total_pages'], $meta['current'] + 2);
    if ($start > 1) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e(url($page, array_merge($cleanExtra, ['p' => 1]))) . '">1</a>';
        if ($start > 2) {
            $html .= '<span class="pagination-ellipsis" aria-hidden="true">&hellip;</span>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $isActive = $i === $meta['current'];
        $cls = $isActive ? 'btn-primary' : 'btn-outline';
        $aria = $isActive ? ' aria-current="page"' : '';
        $html .= '<a class="btn btn-sm ' . $cls . '"' . $aria . ' href="' . e(url($page, array_merge($cleanExtra, ['p' => $i]))) . '">' . $i . '</a>';
    }
    if ($end < $meta['total_pages']) {
        if ($end < $meta['total_pages'] - 1) {
            $html .= '<span class="pagination-ellipsis" aria-hidden="true">&hellip;</span>';
        }
        $html .= '<a class="btn btn-sm btn-outline" href="' . e(url($page, array_merge($cleanExtra, ['p' => $meta['total_pages']]))) . '">' . $meta['total_pages'] . '</a>';
    }
    if ($meta['current'] < $meta['total_pages']) {
        $html .= '<a class="btn btn-sm btn-outline" href="' . e(url($page, array_merge($cleanExtra, ['p' => $meta['current'] + 1]))) . '">Next &raquo;</a>';
    }
    $html .= '</div></nav>';
    return $html;
}

function roleBadge(string $roleSlug, string $roleName): string
{
    $cls = [
        'super_admin'      => 'badge-navy',
        'building_manager' => 'badge-indigo',
        'technician'       => 'badge-amber',
        'tenant'           => 'badge-teal',
    ][$roleSlug] ?? 'badge-blue';
    return '<span class="badge ' . $cls . '">' . e($roleName) . '</span>';
}

function userInitials(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName)) ?: ['U'];
    $init = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $init .= strtoupper(substr(end($parts), 0, 1));
    }
    return $init;
}
