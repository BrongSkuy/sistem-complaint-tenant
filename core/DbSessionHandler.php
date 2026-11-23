<?php
declare(strict_types=1);

/**
 * Custom Database Session Handler.
 * Menjamin sesi PHP 100% persisten di Vercel Serverless (Turso)
 * maupun di XAMPP Lokal (MySQL) menggunakan tabel `user_sessions`.
 */
class DbSessionHandler implements SessionHandlerInterface
{
    private Database $db;
    private int $ttl;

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
                'SELECT payload FROM user_sessions WHERE id = ? AND last_activity >= ?',
                [$id, $cutoff]
            );
            return $row ? (string) $row['payload'] : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    #[\ReturnTypeWillChange]
    public function write($id, $data): bool
    {
        try {
            $now = time();
            $exists = $this->db->fetchColumn('SELECT id FROM user_sessions WHERE id = ?', [$id]);
            if ($exists !== null) {
                $this->db->execute(
                    'UPDATE user_sessions SET payload = ?, last_activity = ? WHERE id = ?',
                    [$data, $now, $id]
                );
            } else {
                $this->db->execute(
                    'INSERT INTO user_sessions (id, payload, last_activity) VALUES (?, ?, ?)',
                    [$id, $data, $now]
                );
            }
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
