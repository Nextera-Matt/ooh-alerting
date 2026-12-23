<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

/**
 * Sends a page to whoever is on call.
 */
interface Notifier
{
    /**
     * Returns only if the page was accepted. Any exception counts as a failed
     * page. Implementations need a timeout shorter than the claim lease.
     */
    public function page(Ticket $ticket, Tier $tier): void;
}
