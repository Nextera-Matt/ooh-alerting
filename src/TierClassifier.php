<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

/**
 * Puts a ticket into the first tier it matches: VIP, priority, watched, keyword.
 *
 * The first three are deliberate choices about a client or ticket. The keyword
 * tier is a guess from the subject line, so it comes last and is the only tier
 * that a skip pattern can silence.
 */
final readonly class TierClassifier
{
    /**
     * @param list<string> $vipClientIds
     * @param list<string> $priorityClientIds
     * @param list<string> $watchedTicketIds
     */
    public function __construct(
        private array $vipClientIds,
        private array $priorityClientIds,
        private array $watchedTicketIds,
        private PhraseMatcher $emergencyKeywords,
        private PhraseMatcher $skipPatterns,
    ) {
    }

    public function classify(Ticket $ticket): Classification
    {
        if (in_array($ticket->clientId, $this->vipClientIds, true)) {
            return new Classification(Tier::Vip, 'VIP client');
        }

        if (in_array($ticket->clientId, $this->priorityClientIds, true)) {
            return new Classification(Tier::Priority, 'priority client');
        }

        if (in_array($ticket->id, $this->watchedTicketIds, true)) {
            return new Classification(Tier::Watched, 'watched ticket');
        }

        $keyword = $this->emergencyKeywords->find($ticket->subject);
        if ($keyword === null) {
            return new Classification(null, 'no matching tier');
        }

        $skip = $this->skipPatterns->find($ticket->subject);
        if ($skip !== null) {
            return new Classification(null, "keyword \"{$keyword}\" skipped by \"{$skip}\"");
        }

        return new Classification(Tier::Keyword, "keyword \"{$keyword}\"");
    }
}
