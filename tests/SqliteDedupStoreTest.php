<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use InvalidArgumentException;
use MattHodges\OohAlerting\DedupStore;
use MattHodges\OohAlerting\SqliteDedupStore;

final class SqliteDedupStoreTest extends DedupStoreContract
{
    private string $path;

    protected function setUp(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'ooh-dedup-');
        self::assertIsString($path);
        $this->path = $path;
    }

    protected function tearDown(): void
    {
        unlink($this->path);
    }

    protected function store(): DedupStore
    {
        return new SqliteDedupStore($this->path, windowSeconds: 1800, leaseSeconds: 120);
    }

    public function testTwoInstancesShareClaims(): void
    {
        $first = $this->store();
        $second = $this->store();

        $claim = $first->claim('t1', self::at(0));
        self::assertNotNull($claim);
        self::assertNull($second->claim('t1', self::at(0)));

        $first->confirm($claim);
        self::assertNull($second->claim('t1', self::at(1799)));
    }

    public function testRacingProcessesNeverClaimTheSameTicket(): void
    {
        $workerCount = 6;
        $ticketCount = 200;

        $workers = [];
        for ($i = 0; $i < $workerCount; $i++) {
            $process = proc_open(
                [PHP_BINARY, __DIR__ . '/Fixtures/claim-worker.php', $this->path, (string) $ticketCount],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w']],
                $pipes,
            );
            self::assertIsResource($process);
            $workers[] = ['process' => $process, 'in' => $pipes[0], 'out' => $pipes[1]];
        }

        foreach ($workers as $worker) {
            self::assertSame("ready\n", fgets($worker['out']));
        }
        foreach ($workers as $worker) {
            fwrite($worker['in'], "go\n");
        }

        $claimed = [];
        foreach ($workers as $worker) {
            $output = stream_get_contents($worker['out']);
            self::assertIsString($output);
            self::assertSame(0, proc_close($worker['process']));
            $claimed = [...$claimed, ...preg_split('/\n/', $output, -1, PREG_SPLIT_NO_EMPTY) ?: []];
        }

        $expected = array_map(static fn (int $i): string => "t{$i}", range(0, $ticketCount - 1));
        sort($expected);
        sort($claimed);
        self::assertSame($expected, $claimed, 'Every ticket must be claimed by exactly one process.');
    }

    public function testZeroLeaseIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SqliteDedupStore($this->path, windowSeconds: 1800, leaseSeconds: 0);
    }
}
