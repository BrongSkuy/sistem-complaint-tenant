<?php
declare(strict_types=1);

/**
 * Custom Database Session Handler dengan Dirty-Check Optimization.
 * Menjamin sesi PHP 100% persisten di Vercel Serverless (Turso)
 * maupun di XAMPP Lokal (MySQL), sekaligus menghindari write ulang
 * saat payload sesi tidak berubah untuk memangkas latensi Turso.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    private Database $db;
    private int $ttl;
    private ?string $loadedId = null;
    private ?string $loadedPayload = null;
    private int $loadedActivity = 0;

    public function __construct(Database $db, int $ttl = 7200)
    {
        $this->db = $db;
        $this->ttl = $ttl;
    }

    #[\ReturnTypeWillChange]
    public function open($path, $name): bool
    {
        return true;
    }

    #[\ReturnTypeWillChange]
    public function close(): bool
    {
        return true;
    }

    #[\ReturnTypeWillChange]
    public function read($id)
    {
        try {
            $cutoff = time() - $this->ttl;
            $row = $this->db->fetchOne(
                'SELECT payload, last_activity FROM user_sessions WHERE id = ? AND last_activity >= ?',
                [$id, $cutoff]
            );
            if ($row) {
                $this->loadedId = (string) $id;
                $this->loadedPayload = (string) $row['payload'];
                $this->loadedActivity = (int) $row['last_activity'];
                return $this->loadedPayload;
            }
            $this->loadedId = null;
            $this->loadedPayload = null;
            $this->loadedActivity = 0;
            return '';
        } catch (Throwable $e) {
            return '';
        }
    }

    #[\ReturnTypeWillChange]
    public function write($id, $data): bool
    {
        try {
            $now = time();
            // Skip write DB jika payload tidak berubah & aktivitas terakhir masih < 60 detik (menghemat 2 HTTP round-trip Turso)
            if (
                $this->loadedId === (string) $id
                && $this->loadedPayload === (string) $data
                && ($now - $this->loadedActivity) < 60
            ) {
                return true;
            }

            // 1 query UPSERT atomik bebas deadlock konkurensi (Turso & MySQL)
            if ($this->db->driverName() === 'turso') {
                $this->db->execute(
                    'INSERT INTO user_sessions (id, payload, last_activity) VALUES (?, ?, ?)
                     ON CONFLICT(id) DO UPDATE SET payload = excluded.payload, last_activity = excluded.last_activity',
                    [(string) $id, (string) $data, $now]
                );
            } else {
                $this->db->execute(
                    'INSERT INTO user_sessions (id, payload, last_activity) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE payload = VALUES(payload), last_activity = VALUES(last_activity)',
                    [(string) $id, (string) $data, $now]
                );
            }
            $this->loadedId = (string) $id;
            $this->loadedPayload = (string) $data;
            $this->loadedActivity = $now;
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    #[\ReturnTypeWillChange]
    public function destroy($id): bool
    {
        try {
            $this->db->execute('DELETE FROM user_sessions WHERE id = ?', [$id]);
            $this->loadedId = null;
            $this->loadedPayload = null;
            $this->loadedActivity = 0;
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    #[\ReturnTypeWillChange]
    public function gc($max_lifetime)
    {
        try {
            $cutoff = time() - max((int) $max_lifetime, $this->ttl);
            return $this->db->execute('DELETE FROM user_sessions WHERE last_activity < ?', [$cutoff]);
        } catch (Throwable $e) {
            return 0;
        }
    }
}
