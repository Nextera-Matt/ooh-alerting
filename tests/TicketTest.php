<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use MattHodges\OohAlerting\InvalidTicket;
use MattHodges\OohAlerting\Ticket;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TicketTest extends TestCase
{
    public function testIntegerIdsAndMissingSubjectAreAccepted(): void
    {
        $ticket = Ticket::fromFeed(['id' => 42, 'client_id' => 7]);

        self::assertSame(['42', '7', ''], [$ticket->id, $ticket->clientId, $ticket->subject]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformed(): iterable
    {
        yield 'not an array' => ['tk-1'];
        yield 'null' => [null];
        yield 'no id' => [['client_id' => 'c', 'subject' => 's']];
        yield 'blank id' => [['id' => ' ', 'client_id' => 'c', 'subject' => 's']];
        yield 'no client id' => [['id' => 't', 'subject' => 's']];
        yield 'array subject' => [['id' => 't', 'client_id' => 'c', 'subject' => ['s']]];
    }

    #[DataProvider('malformed')]
    public function testMalformedTicketsAreRejected(mixed $raw): void
    {
        $this->expectException(InvalidTicket::class);
        Ticket::fromFeed($raw);
    }
}
