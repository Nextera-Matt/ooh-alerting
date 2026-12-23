<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use MattHodges\OohAlerting\BusinessHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BusinessHoursTest extends TestCase
{
    /**
     * Moments are in UTC so that the conversion to London time is under test.
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function moments(): iterable
    {
        yield 'GMT: a second before 09:00' => ['2026-01-14T08:59:59Z', true];
        yield 'GMT: 09:00 exactly' => ['2026-01-14T09:00:00Z', false];
        yield 'GMT: a second before 18:00' => ['2026-01-14T17:59:59Z', false];
        yield 'GMT: 18:00 exactly' => ['2026-01-14T18:00:00Z', true];

        yield 'BST: a second before 09:00' => ['2026-07-15T07:59:59Z', true];
        yield 'BST: 09:00 exactly' => ['2026-07-15T08:00:00Z', false];
        yield 'BST: a second before 18:00' => ['2026-07-15T16:59:59Z', false];
        yield 'BST: 18:00 exactly' => ['2026-07-15T17:00:00Z', true];

        yield 'Friday before clocks go forward, 08:30 GMT' => ['2026-03-27T08:30:00Z', true];
        yield 'Monday after clocks go forward, 09:30 BST' => ['2026-03-30T08:30:00Z', false];
        yield 'Friday before clocks go back, 09:30 BST' => ['2026-10-23T08:30:00Z', false];
        yield 'Monday after clocks go back, 08:30 GMT' => ['2026-10-26T08:30:00Z', true];

        yield 'spring change day, just before the jump' => ['2026-03-29T00:59:59Z', true];
        yield 'spring change day, just after the jump' => ['2026-03-29T01:00:00Z', true];
        yield 'spring change day, midday' => ['2026-03-29T11:00:00Z', true];
        yield 'autumn change day, first 01:30' => ['2026-10-25T00:30:00Z', true];
        yield 'autumn change day, second 01:30' => ['2026-10-25T01:30:00Z', true];
        yield 'autumn change day, midday' => ['2026-10-25T12:00:00Z', true];

        yield 'Saturday midday' => ['2026-01-17T12:00:00Z', true];
        yield 'Sunday midday' => ['2026-01-18T12:00:00Z', true];
        yield 'bank holiday Monday midday' => ['2026-08-31T11:00:00Z', true];
        yield 'day after the bank holiday' => ['2026-09-01T11:00:00Z', false];
    }

    #[DataProvider('moments')]
    public function testOutOfHours(string $utc, bool $expected): void
    {
        $hours = new BusinessHours(bankHolidays: ['2026-08-31']);

        self::assertSame($expected, $hours->isOutOfHours(new DateTimeImmutable($utc)));
    }

    public function testServerDefaultTimezoneIsIgnored(): void
    {
        $original = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');

        try {
            $hours = new BusinessHours();
            self::assertFalse($hours->isOutOfHours(new DateTimeImmutable('2026-01-14T12:00:00Z')));
            self::assertTrue($hours->isOutOfHours(new DateTimeImmutable('2026-01-14T03:00:00Z')));
        } finally {
            date_default_timezone_set($original);
        }
    }

    public function testClockChangeOnAWorkingDay(): void
    {
        // UK clocks change on Sundays. Cairo's went forward at midnight on Friday 24 April 2026.
        $hours = new BusinessHours('Africa/Cairo');

        self::assertTrue($hours->isOutOfHours(new DateTimeImmutable('2026-04-23T06:30:00Z')));
        self::assertFalse($hours->isOutOfHours(new DateTimeImmutable('2026-04-24T06:30:00Z')));
    }

    public function testMistypedBankHolidayIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BusinessHours(bankHolidays: ['2026-02-30']);
    }

    public function testReversedHoursAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BusinessHours(startHour: 18, endHour: 9);
    }
}
