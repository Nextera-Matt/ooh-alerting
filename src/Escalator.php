<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use Closure;
use DateTimeImmutable;
use Throwable;

/**
 * Runs one ticket through the pipeline: hours, tier, dedup, page, audit.
 *
 * process() does not throw for a bad ticket, a failed page, or a failing dedup
 * store or audit log, so one problem cannot stop the rest of a batch. Whenever
 * there is doubt it prefers a second page to a missed one.
 */
final readonly class Escalator
{
    /**
     * @param Closure(string): void $warn Receives problems an operator should see, for example on stderr
     */
    public function __construct(
        private BusinessHours $businessHours,
        private TierClassifier $classifier,
        private DedupStore $dedup,
        private Notifier $notifier,
        private AuditLog $audit,
        private Closure $warn,
    ) {
    }

    /**
     * @param mixed             $rawTicket One item from the ticket feed, not yet validated
     * @param DateTimeImmutable $now       Read this per ticket, not once per batch: claim leases run from it
     */
    public function process(mixed $rawTicket, DateTimeImmutable $now): Decision
    {
        $decision = $this->decide($rawTicket, $now);

        try {
            $this->audit->record($decision);
        } catch (Throwable $error) {
            $ticketId = $decision->ticketId ?? 'unknown ticket';
            ($this->warn)("audit write failed for {$ticketId} ({$decision->outcome->value}): {$error->getMessage()}");
        }

        return $decision;
    }

    private function decide(mixed $rawTicket, DateTimeImmutable $now): Decision
    {
        try {
            $ticket = Ticket::fromFeed($rawTicket);
        } catch (InvalidTicket $error) {
            $id = is_array($rawTicket) ? ($rawTicket['id'] ?? null) : null;
            $id = is_string($id) || is_int($id) ? (string) $id : null;
            ($this->warn)('malformed ticket ' . ($id ?? '(no id)') . ": {$error->getMessage()}");

            return new Decision($now, $id, Outcome::InvalidTicket, null, $error->getMessage());
        }

        if (!$this->businessHours->isOutOfHours($now)) {
            return new Decision($now, $ticket->id, Outcome::NotEscalated, null, 'within business hours');
        }

        $match = $this->classifier->classify($ticket);
        if ($match->tier === null) {
            return new Decision($now, $ticket->id, Outcome::NotEscalated, null, $match->reason);
        }

        try {
            $claim = $this->dedup->claim($ticket->id, $now);
            if ($claim === null) {
                return new Decision(
                    $now,
                    $ticket->id,
                    Outcome::SuppressedDuplicate,
                    $match->tier,
                    'already paged or being paged',
                );
            }
        } catch (Throwable $error) {
            // Without dedup a repeat page is possible. Without a page an outage could be missed.
            ($this->warn)("dedup unavailable, paging {$ticket->id} anyway: {$error->getMessage()}");
            $claim = null;
        }

        return $this->page($ticket, $match->tier, $match->reason, $claim, $now);
    }

    private function page(Ticket $ticket, Tier $tier, string $reason, ?Claim $claim, DateTimeImmutable $now): Decision
    {
        try {
            $this->notifier->page($ticket, $tier);
        } catch (Throwable $error) {
            ($this->warn)("page failed for {$ticket->id}: {$error->getMessage()}");
            $this->settle($claim, $this->dedup->release(...));

            return new Decision($now, $ticket->id, Outcome::PageFailed, $tier, $error->getMessage());
        }

        $this->settle($claim, $this->dedup->confirm(...));

        return new Decision($now, $ticket->id, Outcome::Paged, $tier, $reason);
    }

    /**
     * @param Closure(Claim): void $update
     */
    private function settle(?Claim $claim, Closure $update): void
    {
        if ($claim === null) {
            return;
        }

        try {
            $update($claim);
        } catch (Throwable $error) {
            // The claim still lapses with its lease, so the ticket is retried rather than lost.
            ($this->warn)("dedup update failed for {$claim->ticketId}: {$error->getMessage()}");
        }
    }
}
