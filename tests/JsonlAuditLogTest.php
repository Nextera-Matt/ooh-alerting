<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use DateTimeImmutable;
use MattHodges\OohAlerting\Decision;
use MattHodges\OohAlerting\JsonlAuditLog;
use MattHodges\OohAlerting\Outcome;
use MattHodges\OohAlerting\Tier;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class JsonlAuditLogTest extends TestCase
{
    public function testAppendsOneLinePerDecisionWithTheEventTime(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ooh-audit-');
        self::assertIsString($path);

        try {
            $at = new DateTimeImmutable('2026-07-18T02:00:00+01:00');
            (new JsonlAuditLog($path))->record(new Decision($at, 't1', Outcome::Paged, Tier::Vip, 'VIP client'));
            (new JsonlAuditLog($path))->record(new Decision($at, null, Outcome::InvalidTicket, null, "bad\n\xE9"));

            self::assertStringEqualsFile(
                $path,
                '{"at":"2026-07-18T02:00:00+01:00","ticket_id":"t1","outcome":"paged","tier":"vip","reason":"VIP client"}'
                . "\n"
                . '{"at":"2026-07-18T02:00:00+01:00","ticket_id":null,"outcome":"invalid_ticket","tier":null,"reason":"bad\n'
                . "\u{FFFD}\"}\n",
            );
        } finally {
            unlink($path);
        }
    }

    public function testUnwritablePathThrows(): void
    {
        $log = new JsonlAuditLog(sys_get_temp_dir() . '/ooh-no-such-directory/audit.jsonl');

        $this->expectException(RuntimeException::class);
        $log->record(new Decision(new DateTimeImmutable('@0'), 't1', Outcome::Paged, Tier::Vip, 'VIP client'));
    }
}
