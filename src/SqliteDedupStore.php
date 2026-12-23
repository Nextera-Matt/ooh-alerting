<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Dedup state in a SQLite file, safe to share between pollers on one host.
 */
final readonly class SqliteDedupStore implements DedupStore
{
    private const int LOCK_TIMEOUT_SECONDS = 5;

    private PDO $db;

    public function __construct(
        string $path,
        private int $windowSeconds,
        private int $leaseSeconds,
    ) {
        if ($windowSeconds < 1 || $leaseSeconds < 1) {
            throw new InvalidArgumentException('Dedup window and claim lease must be at least one second.');
        }

        $this->db = new PDO('sqlite:' . $path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => self::LOCK_TIMEOUT_SECONDS,
        ]);
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS claims (
                ticket_id TEXT PRIMARY KEY,
                token TEXT NOT NULL,
                blocked_until INTEGER NOT NULL
            )',
        );
    }

    public function claim(string $ticketId, DateTimeImmutable $now): ?Claim
    {
        $claim = new Claim($ticketId, bin2hex(random_bytes(16)), $now);

        // Check and write in one statement: SQLite allows one writer at a time,
        // so a second poller sees the first one's row and changes nothing.
        $statement = $this->db->prepare(
            'INSERT INTO claims (ticket_id, token, blocked_until)
             VALUES (:ticket_id, :token, :blocked_until)
             ON CONFLICT (ticket_id) DO UPDATE
                SET token = excluded.token, blocked_until = excluded.blocked_until
                WHERE claims.blocked_until <= :now',
        );
        $statement->bindValue('ticket_id', $ticketId);
        $statement->bindValue('token', $claim->token);
        $statement->bindValue('blocked_until', $now->getTimestamp() + $this->leaseSeconds, PDO::PARAM_INT);
        $statement->bindValue('now', $now->getTimestamp(), PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() === 1 ? $claim : null;
    }

    public function confirm(Claim $claim): void
    {
        $statement = $this->db->prepare(
            'UPDATE claims SET blocked_until = :blocked_until WHERE ticket_id = :ticket_id AND token = :token',
        );
        $statement->bindValue('blocked_until', $claim->claimedAt->getTimestamp() + $this->windowSeconds, PDO::PARAM_INT);
        $statement->bindValue('ticket_id', $claim->ticketId);
        $statement->bindValue('token', $claim->token);
        $statement->execute();
    }

    public function release(Claim $claim): void
    {
        $this->db
            ->prepare('DELETE FROM claims WHERE ticket_id = :ticket_id AND token = :token')
            ->execute(['ticket_id' => $claim->ticketId, 'token' => $claim->token]);
    }
}
