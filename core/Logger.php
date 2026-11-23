<?php
declare(strict_types=1);

class Logger
{
    public static function log(string $action, string $module, ?int $targetId, string $description, ?int $userId = null): void
    {
        try {
            $db = Database::getInstance();
            $uid = $userId;
            if ($uid === null && isset($_SESSION['user_id'])) {
                $uid = (int) $_SESSION['user_id'];
            }
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            if (str_contains((string) $ip, ',')) {
                $ip = trim(explode(',', (string) $ip)[0]);
            }
            $ip = substr((string) $ip, 0, 45);

            $db->execute(
                'INSERT INTO activity_logs (user_id, action, module, target_id, description, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$uid, $action, $module, $targetId, $description, $ip, now()]
            );
        } catch (Throwable $e) {
            // Audit log error tidak boleh memutus alur utama aplikasi
        }
    }
}
