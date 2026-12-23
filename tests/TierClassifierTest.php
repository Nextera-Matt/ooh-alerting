<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use MattHodges\OohAlerting\PhraseMatcher;
use MattHodges\OohAlerting\Ticket;
use MattHodges\OohAlerting\Tier;
use MattHodges\OohAlerting\TierClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TierClassifierTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, ?Tier}>
     */
    public static function tickets(): iterable
    {
        yield 'VIP beats every other tier' => ['watched', 'both', 'server down', Tier::Vip];
        yield 'priority beats watched and keyword' => ['watched', 'priority', 'server down', Tier::Priority];
        yield 'watched beats keyword' => ['watched', 'other', 'server down', Tier::Watched];
        yield 'keyword' => ['t1', 'other', 'server down', Tier::Keyword];
        yield 'nothing' => ['t1', 'other', 'invoice', null];

        yield 'skip pattern silences a keyword' => ['t1', 'other', 'TEST TICKET server down', null];
        yield 'skip pattern does not silence VIP' => ['t1', 'both', 'test ticket', Tier::Vip];
        yield 'skip pattern does not silence priority' => ['t1', 'priority', 'test ticket', Tier::Priority];
        yield 'skip pattern does not silence watched' => ['watched', 'other', 'test ticket', Tier::Watched];
        yield 'skip pattern must be whole words' => ['t1', 'other', 'latest ticket: server down', Tier::Keyword];

        yield 'negation still pages' => ['t1', 'other', 'no outage seen, just checking', Tier::Keyword];
    }

    #[DataProvider('tickets')]
    public function testClassify(string $id, string $clientId, string $subject, ?Tier $expected): void
    {
        $classifier = new TierClassifier(
            ['both'],
            ['priority', 'both'],
            ['watched'],
            new PhraseMatcher(['down', 'outage']),
            new PhraseMatcher(['test ticket']),
        );
        $ticket = Ticket::fromFeed(['id' => $id, 'client_id' => $clientId, 'subject' => $subject]);

        self::assertSame($expected, $classifier->classify($ticket)->tier);
    }
}
