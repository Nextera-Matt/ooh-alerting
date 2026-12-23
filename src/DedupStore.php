<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use DateTimeImmutable;

/**
 * Remembers which tickets have been paged, so each pages once per window.
 *
 * Paging takes two steps. A poller claims the ticket, sends the page, then
 * confirms the claim (which starts the dedup window) or releases it (which
 * lets the next poll retry). An unconfirmed claim lapses after a short lease,
 * so a poller that crashes part-way cannot silence a ticket for long.
 */
interface DedupStore
{
    /**
     * Atomically claims a ticket. Returns null if it has already been paged
     * within the window or another poller holds a live claim.
     */
    public function claim(string $ticketId, DateTimeImmutable $now): ?Claim;

    public function confirm(Claim $claim): void;

    public function release(Claim $claim): void;
}
