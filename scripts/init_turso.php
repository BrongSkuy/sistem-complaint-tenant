<?php
declare(strict_types=1);

/**
 * CLI Helper: Push database/schema_turso.sql (12 tabel + seluruh data seed)
 * langsung ke database Turso via HTTP Pipeline API (/v2/pipeline).
 *
 * Penggunaan:
 *   1. Salin .env.example menjadi .env dan isi TURSO_DATABASE_URL & TURSO_AUTH_TOKEN
 *      (atau set lewat environment variable shell).
 *   2. Jalankan: php scripts/init_turso.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Script ini hanya boleh dijalankan melalui CLI.\n");
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/core/Database.php';

$cfg = require dirname(__DIR__) . '/config/database.php';
if (($cfg['driver'] ?? '') !== 'turso') {
    fwrite(STDERR, "[ERROR] Variabel TURSO_DATABASE_URL dan TURSO_AUTH_TOKEN belum terisi di .env atau environment.\n");
    exit(1);
}

$sqlFile = dirname(__DIR__) . '/database/schema_turso.sql';
if (!is_file($sqlFile)) {
    fwrite(STDERR, "[ERROR] File {$sqlFile} tidak ditemukan.\n");
    exit(1);
}

echo "=== TenantCare — Inisialisasi Database Turso ===\n";
echo "Target: " . $cfg['turso']['url'] . "\n";

$rawSql = file_get_contents($sqlFile);
if ($rawSql === false) {
    fwrite(STDERR, "[ERROR] Gagal membaca {$sqlFile}.\n");
    exit(1);
}

// Parse pernyataan SQL dengan aman (menghormati string literal bertanda petik tunggal)
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $inString = false;
    $len = strlen($sql);

    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        // Skip komentar baris --
        if (!$inString && $ch === '-' && $next === '-') {
            while ($i < $len && $sql[$i] !== "\n") {
                $i++;
            }
            continue;
        }

        if ($ch === "'") {
            if ($inString && $next === "'") {
                $buffer .= "''";
                $i++;
                continue;
            }
            $inString = !$inString;
            $buffer .= $ch;
            continue;
        }

        if (!$inString && $ch === ';') {
            $stmt = trim($buffer);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    $tail = trim($buffer);
    if ($tail !== '') {
        $statements[] = $tail;
    }
    return $statements;
}

$stmts = splitSqlStatements($rawSql);
echo "Total pernyataan SQL: " . count($stmts) . "\n";

$db = Database::getInstance();

// Eksekusi dalam batch kecil (maks 25 statement per HTTP pipeline)
$chunkSize = 20;
$chunks = array_chunk($stmts, $chunkSize);
foreach ($chunks as $idx => $chunk) {
    $batch = array_map(static fn(string $s) => ['sql' => $s, 'params' => []], $chunk);
    try {
        $db->executeBatch($batch, false);
        echo sprintf("  [OK] Batch %d/%d (%d statements)\n", $idx + 1, count($chunks), count($chunk));
    } catch (Throwable $e) {
        fwrite(STDERR, sprintf("[FAIL] Batch %d gagal: %s\n", $idx + 1, $e->getMessage()));
        exit(1);
    }
}

// Verifikasi jumlah tabel dan baris inti
$tables = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
echo "\n=== Verifikasi Tabel di Turso (" . count($tables) . " tabel) ===\n";
foreach ($tables as $t) {
    $name = $t['name'];
    $cnt = $db->fetchColumn("SELECT COUNT(*) FROM \"{$name}\"");
    echo sprintf("  - %-24s : %d baris\n", $name, (int) $cnt);
}
echo "\nSelesai! Database Turso siap digunakan untuk TenantCare di Vercel.\n";
