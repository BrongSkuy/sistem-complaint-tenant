<?php
declare(strict_types=1);

class CSRF
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf_token'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function verify(?string $submittedToken = null): bool
    {
        $token = $submittedToken ?? ($_POST['_csrf_token'] ?? '');
        $sessionToken = $_SESSION['_csrf_token'] ?? '';
        return is_string($token) && is_string($sessionToken) && $sessionToken !== '' && hash_equals($sessionToken, $token);
    }

    public static function requireValid(): void
    {
        if (!self::verify()) {
            http_response_code(419);
            flash('error', 'Sesi formulir tidak valid atau telah kedaluwarsa. Silakan ulangi kembali.');
            $back = $_SERVER['HTTP_REFERER'] ?? url('dashboard');
            redirect($back);
        }
    }
}
