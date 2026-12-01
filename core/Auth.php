<?php
declare(strict_types=1);

class Auth
{
    private static ?array $cachedUser = null;
    private static bool $loaded = false;

    public static function initSession(array $appConfig): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $db = Database::getInstance();
        $handler = new DbSessionHandler($db, (int) ($appConfig['session_ttl'] ?? 7200));
        session_set_save_handler($handler, true);

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name((string) ($appConfig['session_name'] ?? 'TENANTCARE_SID'));
        session_set_cookie_params([
            'lifetime' => (int) ($appConfig['session_ttl'] ?? 7200),
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    private static function passwordSignature(string $hash): string
    {
        return substr(hash('sha256', $hash), 0, 16);
    }

    public static function refreshPasswordSignature(string $newPasswordHash): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION['pwd_sig'] = self::passwordSignature($newPasswordHash);
        }
    }

    public static function attempt(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return ['ok' => false, 'error' => 'Email/username dan password wajib diisi.'];
        }

        $db = Database::getInstance();
        $ip = clientIp();
        $windowStart = date('Y-m-d H:i:s', time() - 600); // 10 menit terakhir

        // Gabungkan pengecekan rate-limit + pencarian user dalam 1 batch query
        [$failRows, $userRows] = $db->queryBatch([
            [
                'sql'    => "SELECT COUNT(*) AS cnt FROM activity_logs WHERE action = 'login_failed' AND ip_address = ? AND created_at >= ?",
                'params' => [$ip, $windowStart],
            ],
            [
                'sql'    => 'SELECT u.*, r.name AS role_name, r.slug AS role_slug
                             FROM users u
                             INNER JOIN roles r ON r.id = u.role_id
                             WHERE LOWER(u.email) = LOWER(?) OR LOWER(u.username) = LOWER(?)
                             LIMIT 1',
                'params' => [$identifier, $identifier],
            ],
        ]);

        $recentFails = (int) ($failRows[0]['cnt'] ?? 0);
        if ($recentFails >= 10) {
            return ['ok' => false, 'error' => 'Terlalu banyak percobaan login gagal dari IP Anda. Silakan tunggu 10 menit sebelum mencoba kembali.'];
        }

        $user = $userRows[0] ?? null;
        $hashToVerify = $user
            ? (string) $user['password_hash']
            : '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
        $passwordOk = password_verify($password, $hashToVerify);

        if (!$user || !$passwordOk) {
            Logger::log('login_failed', 'auth', null, 'Percobaan login gagal untuk identitas: ' . $identifier, null);
            return ['ok' => false, 'error' => 'Email/username atau password salah.'];
        }

        if ((int) $user['is_active'] !== 1) {
            return ['ok' => false, 'error' => 'Akun Anda sedang dinonaktifkan. Hubungi administrator.'];
        }

        session_regenerate_id(true);
        unset($_SESSION['_csrf_token']);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['pwd_sig'] = self::passwordSignature((string) $user['password_hash']);
        $_SESSION['logged_in_at'] = time();

        $ts = now();
        $loginDesc = mb_substr('Login berhasil sebagai ' . $user['full_name'] . ' (' . $user['role_name'] . ')', 0, 255);
        $db->executeBatch([
            ['sql' => 'UPDATE users SET last_login_at = ?, updated_at = ? WHERE id = ?', 'params' => [$ts, $ts, (int) $user['id']]],
            [
                'sql'    => 'INSERT INTO activity_logs (user_id, action, module, target_id, description, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                'params' => [(int) $user['id'], 'login', 'auth', (int) $user['id'], $loginDesc, $ip, $ts],
            ],
        ]);
        unset($user['password_hash']);
        self::$cachedUser = $user;
        self::$loaded = true;

        return ['ok' => true, 'user' => $user];
    }

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$cachedUser;
        }
        self::$loaded = true;

        if (empty($_SESSION['user_id'])) {
            self::$cachedUser = null;
            return null;
        }

        $uid = (int) $_SESSION['user_id'];
        $db = Database::getInstance();

        // Muat profil user + seluruh izin RBAC role-nya dalam 1 single HTTP round-trip
        [$userRows, $permRows] = $db->queryBatch([
            [
                'sql'    => 'SELECT u.id, u.role_id, u.full_name, u.username, u.email, u.phone, u.password_hash, u.is_active, u.last_login_at, u.created_at,
                                    r.name AS role_name, r.slug AS role_slug
                             FROM users u
                             INNER JOIN roles r ON r.id = u.role_id
                             WHERE u.id = ? AND u.is_active = 1
                             LIMIT 1',
                'params' => [$uid],
            ],
            [
                'sql'    => 'SELECT p.slug
                             FROM users u
                             INNER JOIN role_permissions rp ON rp.role_id = u.role_id
                             INNER JOIN permissions p ON p.id = rp.permission_id
                             WHERE u.id = ? AND u.is_active = 1',
                'params' => [$uid],
            ],
        ]);

        $user = $userRows[0] ?? null;
        if (!$user) {
            unset($_SESSION['user_id'], $_SESSION['pwd_sig']);
            self::$cachedUser = null;
            return null;
        }

        $currentSig = self::passwordSignature((string) $user['password_hash']);
        if (!empty($_SESSION['pwd_sig']) && !hash_equals((string) $_SESSION['pwd_sig'], $currentSig)) {
            unset($_SESSION['user_id'], $_SESSION['pwd_sig']);
            self::$cachedUser = null;
            return null;
        }
        $_SESSION['pwd_sig'] = $currentSig;
        unset($user['password_hash']);

        RBAC::primeRolePermissions((int) $user['role_id'], $permRows);
        self::$cachedUser = $user;
        return $user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function requireAuth(): void
    {
        if (!self::check()) {
            flash('error', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
            redirect(url('login'));
        }
    }

    public static function logout(): void
    {
        $user = self::user();
        if ($user) {
            Logger::log('logout', 'auth', (int) $user['id'], 'Logout oleh ' . $user['full_name'], (int) $user['id']);
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
        }
        session_destroy();
        self::$cachedUser = null;
        self::$loaded = false;
    }
}
