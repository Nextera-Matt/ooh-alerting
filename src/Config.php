<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

/**
 * Every setting, with its type. Values live in config.php.
 */
final readonly class Config
{
    /**
     * @param list<string> $vipClientIds
     * @param list<string> $priorityClientIds
     * @param list<string> $watchedTicketIds
     * @param list<string> $emergencyKeywords
     * @param list<string> $skipPatterns
     * @param list<string> $bankHolidays
     */
    public function __construct(
        public array $vipClientIds,
        public array $priorityClientIds,
        public array $watchedTicketIds,
        public array $emergencyKeywords,
        public array $skipPatterns,
        public array $bankHolidays,
        public string $timezone = 'Europe/London',
        public int $businessStartHour = 9,
        public int $businessEndHour = 18,
        public int $dedupWindowSeconds = 1800,
        public int $claimLeaseSeconds = 120,
    ) {
    }

    public function businessHours(): BusinessHours
    {
        return new BusinessHours(
            $this->timezone,
            $this->bankHolidays,
            $this->businessStartHour,
            $this->businessEndHour,
        );
    }

    public function classifier(): TierClassifier
    {
        return new TierClassifier(
            $this->vipClientIds,
            $this->priorityClientIds,
            $this->watchedTicketIds,
            new PhraseMatcher($this->emergencyKeywords),
            new PhraseMatcher($this->skipPatterns),
        );
    }
}
