<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use DateTimeImmutable;

/**
 * What happened to one ticket on one poll, and why.
 */
final readonly class Decision
{
    public function __construct(
        public DateTimeImmutable $at,
        public ?string $ticketId,
        public Outcome $outcome,
        public ?Tier $tier,
        public string $reason,
    ) {
    }
}
