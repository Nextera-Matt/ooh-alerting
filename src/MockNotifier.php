<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use RuntimeException;

/**
 * Stands in for a real on-call provider. It makes no network calls: it keeps
 * pages in memory and can be told to fail, so the failure path can be seen.
 */
final class MockNotifier implements Notifier
{
    /** @var list<array{ticket_id: string, tier: string, subject: string}> */
    private array $sent = [];

    /**
     * @param array<string, int> $failures Ticket id => how many attempts fail before one succeeds
     */
    public function __construct(private array $failures = [])
    {
    }

    public function page(Ticket $ticket, Tier $tier): void
    {
        if (($this->failures[$ticket->id] ?? 0) > 0) {
            $this->failures[$ticket->id]--;
            throw new RuntimeException('simulated provider error');
        }

        $this->sent[] = ['ticket_id' => $ticket->id, 'tier' => $tier->value, 'subject' => $ticket->subject];
    }

    /**
     * @return list<array{ticket_id: string, tier: string, subject: string}>
     */
    public function sent(): array
    {
        return $this->sent;
    }
}
