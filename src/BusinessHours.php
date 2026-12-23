<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Decides whether a moment falls outside business hours.
 *
 * Business hours are weekdays from the start hour (inclusive) to the end hour
 * (exclusive), except bank holidays, on the local clock of one explicit
 * timezone. PHP's default timezone is never consulted.
 */
final readonly class BusinessHours
{
    private DateTimeZone $timezone;

    /** @var list<string> */
    private array $bankHolidays;

    /**
     * @param list<string> $bankHolidays Local dates as YYYY-MM-DD
     */
    public function __construct(
        string $timezone = 'Europe/London',
        array $bankHolidays = [],
        private int $startHour = 9,
        private int $endHour = 18,
    ) {
        if ($startHour < 0 || $endHour > 24 || $startHour >= $endHour) {
            throw new InvalidArgumentException("Business hours {$startHour} to {$endHour} are not a valid range.");
        }

        foreach ($bankHolidays as $date) {
            // A mistyped date would otherwise never match, so nobody would be paged that day.
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException("Bank holiday '{$date}' is not a valid YYYY-MM-DD date.");
            }
        }

        $this->timezone = new DateTimeZone($timezone);
        $this->bankHolidays = $bankHolidays;
    }

    public function isOutOfHours(DateTimeImmutable $moment): bool
    {
        $local = $moment->setTimezone($this->timezone);

        if ((int) $local->format('N') >= 6 || in_array($local->format('Y-m-d'), $this->bankHolidays, true)) {
            return true;
        }

        $hour = (int) $local->format('G');

        return $hour < $this->startHour || $hour >= $this->endHour;
    }
}
