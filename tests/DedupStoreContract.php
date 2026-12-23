<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use DateTimeImmutable;
use MattHodges\OohAlerting\DedupStore;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour every DedupStore must have: 1800 second window, 120 second lease.
 */
abstract class DedupStoreContract extends TestCase
{
    abstract protected function store(): DedupStore;

    public function testTicketIsClaimedOnce(): void
    {
        $store = $this->store();

        self::assertNotNull($store->claim('t1', self::at(0)));
        self::assertNull($store->claim('t1', self::at(0)));
        self::assertNotNull($store->claim('t2', self::at(0)));
    }

    public function testConfirmedClaimBlocksForTheWholeWindow(): void
    {
        $store = $this->store();
        $claim = $store->claim('t1', self::at(0));
        self::assertNotNull($claim);
        $store->confirm($claim);

        self::assertNull($store->claim('t1', self::at(1799)));
        self::assertNotNull($store->claim('t1', self::at(1800)));
    }

    public function testReleasedClaimCanBeRetriedAtOnce(): void
    {
        $store = $this->store();
        $claim = $store->claim('t1', self::at(0));
        self::assertNotNull($claim);
        $store->release($claim);

        self::assertNotNull($store->claim('t1', self::at(0)));
    }

    public function testClaimLeftByACrashLapsesAfterTheLease(): void
    {
        $store = $this->store();
        $store->claim('t1', self::at(0));

        self::assertNull($store->claim('t1', self::at(119)));
        self::assertNotNull($store->claim('t1', self::at(120)));
    }

    public function testLapsedOwnerCannotTouchTheNewClaim(): void
    {
        $store = $this->store();
        $old = $store->claim('t1', self::at(0));
        self::assertNotNull($old);
        self::assertNotNull($store->claim('t1', self::at(120)));

        $store->release($old);
        self::assertNull($store->claim('t1', self::at(121)));

        $store->confirm($old);
        self::assertNotNull($store->claim('t1', self::at(240)));
    }

    protected static function at(int $seconds): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . (1_768_615_200 + $seconds));
    }
}
