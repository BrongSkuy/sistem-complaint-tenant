<?php
declare(strict_types=1);

/**
 * Konfigurasi Dual-Driver Database:
 * 1. Jika TURSO_DATABASE_URL & TURSO_AUTH_TOKEN tersedia (Vercel Live / .env lokal),
 *    aplikasi otomatis menggunakan Turso HTTP Pipeline API.
 * 2. Jika tidak tersedia (XAMPP lokal / pengujian dosen), otomatis menggunakan MySQL PDO.
 */

// Muat file .env lokal jika ada (tidak mengganggu ENV Vercel)
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath) && is_readable($envPath)) {
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines !== false) {
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $trimmed, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");
            if ($k !== '' && getenv($k) === false) {
                putenv("{$k}={$v}");
                $_ENV[$k] = $v;
            }
        }
    }
}

$tursoUrl   = trim((string) (getenv('TURSO_DATABASE_URL') ?: ''));
$tursoToken = trim((string) (getenv('TURSO_AUTH_TOKEN') ?: ''));

return [
    'driver' => ($tursoUrl !== '' && $tursoToken !== '') ? 'turso' : 'mysql',
    'turso'  => [
        'url'   => $tursoUrl,
        'token' => $tursoToken,
    ],
    'mysql'  => [
        'host'    => getenv('DB_HOST') ?: '127.0.0.1',
        'port'    => (int) (getenv('DB_PORT') ?: 3306),
        'dbname'  => getenv('DB_NAME') ?: 'db_complaint_tenant',
        'user'    => getenv('DB_USER') ?: 'root',
        'pass'    => getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '',
        'charset' => 'utf8mb4',
        'ssl'     => filter_var(getenv('DB_SSL') ?: false, FILTER_VALIDATE_BOOLEAN),
    ],
];
