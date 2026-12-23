<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests\Support;

use DateTimeImmutable;
use MattHodges\OohAlerting\Claim;
use MattHodges\OohAlerting\DedupStore;

/**
 * Held to the same contract tests as the SQLite store.
 */
final class InMemoryDedupStore implements DedupStore
{
    /** @var array<string, array{token: string, blockedUntil: int}> */
    private array $claims = [];

    private int $nextToken = 1;

    public function __construct(
        private readonly int $windowSeconds = 1800,
        private readonly int $leaseSeconds = 120,
    ) {
    }

    public function claim(string $ticketId, DateTimeImmutable $now): ?Claim
    {
        if (isset($this->claims[$ticketId]) && $this->claims[$ticketId]['blockedUntil'] > $now->getTimestamp()) {
            return null;
        }

        $claim = new Claim($ticketId, (string) $this->nextToken++, $now);
        $this->claims[$ticketId] = [
            'token' => $claim->token,
            'blockedUntil' => $now->getTimestamp() + $this->leaseSeconds,
        ];

        return $claim;
    }

    public function confirm(Claim $claim): void
    {
        if ($this->owns($claim)) {
            $this->claims[$claim->ticketId] = [
                'token' => $claim->token,
                'blockedUntil' => $claim->claimedAt->getTimestamp() + $this->windowSeconds,
            ];
        }
    }

    public function release(Claim $claim): void
    {
        if ($this->owns($claim)) {
            unset($this->claims[$claim->ticketId]);
        }
    }

    private function owns(Claim $claim): bool
    {
        return ($this->claims[$claim->ticketId]['token'] ?? null) === $claim->token;
    }
}
