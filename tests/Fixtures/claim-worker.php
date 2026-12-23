<?php

declare(strict_types=1);

// Run by SqliteDedupStoreTest: claims every ticket it is given and prints the ones it won.

use MattHodges\OohAlerting\SqliteDedupStore;

require __DIR__ . '/../../vendor/autoload.php';

/** @var list<string> $argv */
[, $path, $ticketCount] = $argv;
$store = new SqliteDedupStore($path, 1800, 120);
$now = new DateTimeImmutable('2026-01-17T02:00:00Z');

// Tell the parent we are ready, then wait so that all workers start together.
echo "ready\n";
fgets(STDIN);

for ($i = 0; $i < (int) $ticketCount; $i++) {
    if ($store->claim("t{$i}", $now) !== null) {
        echo "t{$i}\n";
    }
}
