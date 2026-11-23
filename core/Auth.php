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

    public static function attempt(string $identifier, string $password): array
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return ['ok' => false, 'error' => 'Email/username dan password wajib diisi.'];
        }

        $db = Database::getInstance();
        $user = $db->fetchOne(
            'SELECT u.*, r.name AS role_name, r.slug AS role_slug
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE LOWER(u.email) = LOWER(?) OR LOWER(u.username) = LOWER(?)
             LIMIT 1',
            [$identifier, $identifier]
        );

        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            Logger::log('login_failed', 'auth', null, 'Percobaan login gagal untuk identitas: ' . $identifier, null);
            return ['ok' => false, 'error' => 'Email/username atau password salah.'];
        }

        if ((int) $user['is_active'] !== 1) {
            return ['ok' => false, 'error' => 'Akun Anda sedang dinonaktifkan. Hubungi administrator.'];
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['logged_in_at'] = time();

        $db->execute('UPDATE users SET last_login_at = ?, updated_at = ? WHERE id = ?', [now(), now(), (int) $user['id']]);
        self::$cachedUser = $user;
        self::$loaded = true;

        Logger::log('login', 'auth', (int) $user['id'], 'Login berhasil sebagai ' . $user['full_name'] . ' (' . $user['role_name'] . ')', (int) $user['id']);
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

        $db = Database::getInstance();
        $user = $db->fetchOne(
            'SELECT u.id, u.role_id, u.full_name, u.username, u.email, u.phone, u.is_active, u.last_login_at, u.created_at,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1
             LIMIT 1',
            [(int) $_SESSION['user_id']]
        );

        if (!$user) {
            unset($_SESSION['user_id']);
            self::$cachedUser = null;
            return null;
        }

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
