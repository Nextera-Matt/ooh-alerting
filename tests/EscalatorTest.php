<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use DateTimeImmutable;
use MattHodges\OohAlerting\BusinessHours;
use MattHodges\OohAlerting\Claim;
use MattHodges\OohAlerting\DedupStore;
use MattHodges\OohAlerting\Escalator;
use MattHodges\OohAlerting\MockNotifier;
use MattHodges\OohAlerting\Outcome;
use MattHodges\OohAlerting\PhraseMatcher;
use MattHodges\OohAlerting\Tests\Support\InMemoryAuditLog;
use MattHodges\OohAlerting\Tests\Support\InMemoryDedupStore;
use MattHodges\OohAlerting\Tier;
use MattHodges\OohAlerting\TierClassifier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EscalatorTest extends TestCase
{
    private const array OUTAGE = ['id' => 't1', 'client_id' => 'c1', 'subject' => 'Server down'];

    private InMemoryAuditLog $audit;

    /** @var list<string> */
    private array $warnings = [];

    protected function setUp(): void
    {
        $this->audit = new InMemoryAuditLog();
    }

    public function testOutOfHoursEmergencyPagesAndIsAudited(): void
    {
        $notifier = new MockNotifier();
        $now = self::saturday('02:00');

        $decision = $this->escalator($notifier)->process(self::OUTAGE, $now);

        self::assertSame(Outcome::Paged, $decision->outcome);
        self::assertSame(Tier::Keyword, $decision->tier);
        self::assertSame($now, $decision->at);
        self::assertSame([$decision], $this->audit->decisions);
        self::assertSame(['t1'], array_column($notifier->sent(), 'ticket_id'));
        self::assertSame([], $this->warnings);
    }

    public function testInHoursAndUnmatchedTicketsDoNotPage(): void
    {
        $notifier = new MockNotifier();
        $escalator = $this->escalator($notifier);

        $inHours = $escalator->process(self::OUTAGE, new DateTimeImmutable('2026-01-14T12:00:00Z'));
        $unmatched = $escalator->process(['subject' => 'Invoice'] + self::OUTAGE, self::saturday('02:00'));

        self::assertSame([Outcome::NotEscalated, 'within business hours'], [$inHours->outcome, $inHours->reason]);
        self::assertSame([Outcome::NotEscalated, 'no matching tier'], [$unmatched->outcome, $unmatched->reason]);
        self::assertSame([], $notifier->sent());
    }

    public function testRepeatIsSuppressedUntilTheWindowEnds(): void
    {
        $escalator = $this->escalator(new MockNotifier());

        self::assertSame(Outcome::Paged, $escalator->process(self::OUTAGE, self::saturday('02:00'))->outcome);
        self::assertSame(
            Outcome::SuppressedDuplicate,
            $escalator->process(self::OUTAGE, self::saturday('02:29'))->outcome,
        );
        self::assertSame(Outcome::Paged, $escalator->process(self::OUTAGE, self::saturday('02:30'))->outcome);
    }

    public function testFailedPageIsRecordedAndRetriedAndTheBatchContinues(): void
    {
        $notifier = new MockNotifier(failures: ['t1' => 1]);
        $escalator = $this->escalator($notifier);

        $failed = $escalator->process(self::OUTAGE, self::saturday('02:00'));
        $next = $escalator->process(['id' => 't2'] + self::OUTAGE, self::saturday('02:00'));
        $retry = $escalator->process(self::OUTAGE, self::saturday('02:01'));

        self::assertSame([Outcome::PageFailed, 'simulated provider error'], [$failed->outcome, $failed->reason]);
        self::assertSame([Outcome::Paged, Outcome::Paged], [$next->outcome, $retry->outcome]);
        self::assertSame([$failed, $next, $retry], $this->audit->decisions);
        self::assertSame(['page failed for t1: simulated provider error'], $this->warnings);
    }

    public function testAuditFailureKeepsPagingAndKeepsDedupState(): void
    {
        $notifier = new MockNotifier();
        $escalator = $this->escalator($notifier);
        $this->audit->broken = true;

        $escalator->process(self::OUTAGE, self::saturday('02:00'));
        $repeat = $escalator->process(self::OUTAGE, self::saturday('02:05'));

        self::assertCount(1, $notifier->sent());
        self::assertSame(Outcome::SuppressedDuplicate, $repeat->outcome);
        self::assertSame([
            'audit write failed for t1 (paged): disk full',
            'audit write failed for t1 (suppressed_duplicate): disk full',
        ], $this->warnings);
    }

    public function testMalformedTicketIsRecordedAndSurfaced(): void
    {
        $escalator = $this->escalator(new MockNotifier());

        $noClient = $escalator->process(['id' => 't1', 'subject' => 'Server down'], self::saturday('02:00'));
        $notArray = $escalator->process(null, self::saturday('02:00'));

        self::assertSame([Outcome::InvalidTicket, 't1'], [$noClient->outcome, $noClient->ticketId]);
        self::assertSame([Outcome::InvalidTicket, null], [$notArray->outcome, $notArray->ticketId]);
        self::assertSame([$noClient, $notArray], $this->audit->decisions);
        self::assertCount(2, $this->warnings);
    }

    public function testBrokenDedupStoreStillPages(): void
    {
        $notifier = new MockNotifier();
        $store = $this->createStub(DedupStore::class);
        $store->method('claim')->willThrowException(new RuntimeException('database is locked'));

        $decision = $this->escalator($notifier, $store)->process(self::OUTAGE, self::saturday('02:00'));

        self::assertSame(Outcome::Paged, $decision->outcome);
        self::assertCount(1, $notifier->sent());
        self::assertSame(['dedup unavailable, paging t1 anyway: database is locked'], $this->warnings);
    }

    public function testFailureToConfirmIsSurfacedAndStillCountsAsPaged(): void
    {
        $now = self::saturday('02:00');
        $store = $this->createStub(DedupStore::class);
        $store->method('claim')->willReturn(new Claim('t1', 'token', $now));
        $store->method('confirm')->willThrowException(new RuntimeException('disk full'));

        $decision = $this->escalator(new MockNotifier(), $store)->process(self::OUTAGE, $now);

        self::assertSame(Outcome::Paged, $decision->outcome);
        self::assertSame(['dedup update failed for t1: disk full'], $this->warnings);
    }

    private function escalator(MockNotifier $notifier, DedupStore $store = new InMemoryDedupStore()): Escalator
    {
        return new Escalator(
            new BusinessHours(),
            new TierClassifier([], [], [], new PhraseMatcher(['down']), new PhraseMatcher([])),
            $store,
            $notifier,
            $this->audit,
            function (string $problem): void {
                $this->warnings[] = $problem;
            },
        );
    }

    private static function saturday(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-01-17T{$time}:00Z");
    }
}
