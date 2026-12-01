<?php
declare(strict_types=1);

/**
 * Dual-Driver Database Abstraction (0 external dependencies).
 * - Mode Live (Vercel): Turso HTTP Pipeline API v2 (/v2/pipeline) via persistent cURL Keep-Alive + queryBatch()
 * - Mode Lokal (XAMPP / Pengujian Dosen): MySQL via PDO Prepared Statements
 */
class Database
{
    private static ?self $instance = null;
    private string $driver;
    private ?PDO $pdo = null;
    private string $tursoEndpoint = '';
    private string $tursoToken = '';
    /** @var resource|\CurlHandle|null */
    private $curlHandle = null;

    private function __construct(array $config)
    {
        $this->driver = $config['driver'] ?? 'mysql';

        if ($this->driver === 'turso') {
            $rawUrl = rtrim((string) ($config['turso']['url'] ?? ''), '/');
            $httpUrl = preg_replace('#^(libsql|turso)://#i', 'https://', $rawUrl);
            $this->tursoEndpoint = $httpUrl . '/v2/pipeline';
            $this->tursoToken = (string) ($config['turso']['token'] ?? '');
            if ($this->tursoEndpoint === '/v2/pipeline' || $this->tursoToken === '') {
                throw new RuntimeException('Konfigurasi TURSO_DATABASE_URL / TURSO_AUTH_TOKEN tidak lengkap.');
            }
            return;
        }

        // Mode MySQL PDO
        $m = $config['mysql'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $m['host'],
            $m['port'],
            $m['dbname'],
            $m['charset'] ?? 'utf8mb4'
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        if (!empty($m['ssl'])) {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }

        $this->pdo = new PDO($dsn, $m['user'], $m['pass'], $options);
    }

    public function __destruct()
    {
        if ($this->curlHandle !== null) {
            @curl_close($this->curlHandle);
            $this->curlHandle = null;
        }
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            $config = require dirname(__DIR__) . '/config/database.php';
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    public function driverName(): string
    {
        return $this->driver;
    }

    /**
     * Menyiapkan & mengeksekusi PDOStatement dengan tipe parameter eksplisit
     * agar kompatibel penuh dengan MariaDB XAMPP (LIMIT ? OFFSET ?) & MySQL Strict Mode.
     */
    private function prepareAndExecute(string $sql, array $params): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        foreach (array_values($params) as $idx => $val) {
            $pos = $idx + 1;
            if ($val === null) {
                $stmt->bindValue($pos, null, PDO::PARAM_NULL);
            } elseif (is_bool($val)) {
                $stmt->bindValue($pos, $val ? 1 : 0, PDO::PARAM_INT);
            } elseif (is_int($val)) {
                $stmt->bindValue($pos, $val, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($pos, (string) $val, PDO::PARAM_STR);
            }
        }
        $stmt->execute();
        return $stmt;
    }

    /**
     * Menjalankan SELECT dan mengembalikan array baris asosiatif.
     */
    public function query(string $sql, array $params = []): array
    {
        if ($this->driver === 'turso') {
            $res = $this->tursoPipeline([['sql' => $sql, 'params' => $params]]);
            return $this->parseTursoRows($res[0]);
        }

        return $this->prepareAndExecute($sql, $params)->fetchAll();
    }

    /**
     * Menjalankan banyak SELECT sekaligus dalam 1 HTTP round-trip pada Turso
     * (dan eksekusi berurutan pada PDO MySQL) untuk performa optimal.
     * @param array<int, array{sql: string, params?: array}> $queries
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function queryBatch(array $queries): array
    {
        if (empty($queries)) {
            return [];
        }

        if ($this->driver === 'turso') {
            $stmts = [];
            foreach ($queries as $q) {
                $stmts[] = ['sql' => $q['sql'], 'params' => $q['params'] ?? []];
            }
            $rawResults = $this->tursoPipeline($stmts);
            $out = [];
            foreach ($rawResults as $res) {
                $out[] = $this->parseTursoRows($res);
            }
            return $out;
        }

        $out = [];
        foreach ($queries as $q) {
            $out[] = $this->prepareAndExecute($q['sql'], $q['params'] ?? [])->fetchAll();
        }
        return $out;
    }

    /**
     * Mengembalikan 1 baris pertama atau null.
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $rows = $this->query($sql, $params);
        return $rows[0] ?? null;
    }

    /**
     * Mengembalikan nilai kolom pertama dari baris pertama.
     */
    public function fetchColumn(string $sql, array $params = [])
    {
        $row = $this->fetchOne($sql, $params);
        if ($row === null) {
            return null;
        }
        return reset($row);
    }

    /**
     * Menjalankan UPDATE / DELETE / DDL dan mengembalikan jumlah baris terdampak.
     */
    public function execute(string $sql, array $params = []): int
    {
        if ($this->driver === 'turso') {
            $res = $this->tursoPipeline([
                ['sql' => 'PRAGMA foreign_keys = ON', 'params' => []],
                ['sql' => $sql, 'params' => $params],
            ]);
            return (int) ($res[1]['affected_row_count'] ?? 0);
        }

        return $this->prepareAndExecute($sql, $params)->rowCount();
    }

    /**
     * Menjalankan INSERT dan mengembalikan ID terakhir (int).
     */
    public function insert(string $sql, array $params = []): int
    {
        if ($this->driver === 'turso') {
            $res = $this->tursoPipeline([
                ['sql' => 'PRAGMA foreign_keys = ON', 'params' => []],
                ['sql' => $sql, 'params' => $params],
            ]);
            return (int) ($res[1]['last_insert_rowid'] ?? 0);
        }

        $this->prepareAndExecute($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Menjalankan sekumpulan pernyataan SQL secara atomik (transaksi).
     * @param array<int, array{sql: string, params?: array}> $statements
     */
    public function executeBatch(array $statements, bool $enableFk = true): void
    {
        if (empty($statements)) {
            return;
        }

        if ($this->driver === 'turso') {
            $pipeline = [
                ['sql' => $enableFk ? 'PRAGMA foreign_keys = ON' : 'PRAGMA foreign_keys = OFF', 'params' => []],
                ['sql' => 'BEGIN', 'params' => []],
            ];
            foreach ($statements as $st) {
                $pipeline[] = [
                    'sql'    => $st['sql'],
                    'params' => $st['params'] ?? [],
                ];
            }
            $pipeline[] = ['sql' => 'COMMIT', 'params' => []];
            $this->tursoPipeline($pipeline);
            return;
        }

        $this->pdo->beginTransaction();
        try {
            foreach ($statements as $st) {
                $this->prepareAndExecute($st['sql'], $st['params'] ?? []);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mengirim batch request ke Turso HTTP Pipeline API v2 menggunakan koneksi cURL persisten (HTTP/2 Keep-Alive).
     */
    private function tursoPipeline(array $statements): array
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Ekstensi PHP cURL dibutuhkan untuk koneksi Turso.');
        }

        $requests = [];
        foreach ($statements as $st) {
            $stmtObj = ['sql' => $st['sql']];
            if (!empty($st['params'])) {
                $stmtObj['args'] = array_map([$this, 'encodeTursoArg'], array_values($st['params']));
            }
            $requests[] = [
                'type' => 'execute',
                'stmt' => $stmtObj,
            ];
        }
        $requests[] = ['type' => 'close'];

        $payload = json_encode(['requests' => $requests], JSON_UNESCAPED_UNICODE);
        if ($payload === false) {
            throw new RuntimeException('Gagal mengkodekan payload JSON Turso.');
        }

        if ($this->curlHandle === null) {
            $ch = curl_init($this->tursoEndpoint);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 25,
                CURLOPT_TCP_KEEPALIVE  => 1,
                CURLOPT_FORBID_REUSE   => false,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $this->tursoToken,
                    'Content-Type: application/json',
                    'Connection: keep-alive',
                ],
            ]);
            if (defined('CURL_HTTP_VERSION_2TLS')) {
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_2TLS);
            }
            $skipVerify = filter_var(getenv('TURSO_SKIP_SSL_VERIFY') ?: false, FILTER_VALIDATE_BOOLEAN);
            if ($skipVerify) {
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            }
            $this->curlHandle = $ch;
        }

        curl_setopt($this->curlHandle, CURLOPT_POSTFIELDS, $payload);

        $raw = curl_exec($this->curlHandle);
        $httpCode = (int) curl_getinfo($this->curlHandle, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($this->curlHandle);

        if ($raw === false) {
            // Reset handle jika koneksi terputus
            @curl_close($this->curlHandle);
            $this->curlHandle = null;
            throw new RuntimeException('Koneksi ke Turso gagal: ' . $curlErr);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || $httpCode >= 400) {
            $msg = is_array($decoded) ? ($decoded['error'] ?? json_encode($decoded)) : substr($raw, 0, 300);
            throw new RuntimeException("Turso HTTP {$httpCode}: {$msg}");
        }

        $results = [];
        foreach ($decoded['results'] ?? [] as $item) {
            if (($item['type'] ?? '') === 'error') {
                $errMsg = $item['error']['message'] ?? 'Unknown Turso SQL error';
                throw new RuntimeException('Turso SQL Error: ' . $errMsg);
            }
            if (($item['response']['type'] ?? '') === 'execute') {
                $results[] = $item['response']['result'] ?? [];
            }
        }
        return $results;
    }

    private function encodeTursoArg($val): array
    {
        if ($val === null) {
            return ['type' => 'null'];
        }
        if (is_bool($val)) {
            return ['type' => 'integer', 'value' => $val ? '1' : '0'];
        }
        if (is_int($val)) {
            return ['type' => 'integer', 'value' => (string) $val];
        }
        if (is_float($val)) {
            return ['type' => 'float', 'value' => $val];
        }
        return ['type' => 'text', 'value' => (string) $val];
    }

    private function parseTursoRows(array $result): array
    {
        $cols = $result['cols'] ?? [];
        $rawRows = $result['rows'] ?? [];
        $parsed = [];

        foreach ($rawRows as $row) {
            $assoc = [];
            foreach ($cols as $idx => $col) {
                $colName = $col['name'] ?? (string) $idx;
                $cell = $row[$idx] ?? ['type' => 'null'];
                $type = $cell['type'] ?? 'null';

                if ($type === 'null') {
                    $assoc[$colName] = null;
                } elseif ($type === 'integer') {
                    $assoc[$colName] = (int) $cell['value'];
                } elseif ($type === 'float') {
                    $assoc[$colName] = (float) $cell['value'];
                } elseif ($type === 'blob') {
                    $assoc[$colName] = base64_decode((string) ($cell['base64'] ?? ''));
                } else {
                    $assoc[$colName] = (string) ($cell['value'] ?? '');
                }
            }
            $parsed[] = $assoc;
        }
        return $parsed;
    }
}
