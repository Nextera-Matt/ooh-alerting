<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use DateTimeImmutable;

/**
 * One poller's right to page one ticket. The token stops a poller whose lease
 * has lapsed from changing a claim that now belongs to someone else.
 */
final readonly class Claim
{
    public function __construct(
        public string $ticketId,
        public string $token,
        public DateTimeImmutable $claimedAt,
    ) {
    }
}
