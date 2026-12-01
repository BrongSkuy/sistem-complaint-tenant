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
            $ip = clientIp();
            $safeAction = mb_substr($action, 0, 60);
            $safeModule = mb_substr($module, 0, 60);
            $safeDesc   = mb_substr($description, 0, 255);

            $db->execute(
                'INSERT INTO activity_logs (user_id, action, module, target_id, description, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$uid, $safeAction, $safeModule, $targetId, $safeDesc, $ip, now()]
            );
        } catch (Throwable $e) {
            // Audit log error tidak boleh memutus alur utama aplikasi
        }
    }
}
