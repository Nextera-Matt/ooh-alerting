<?php

declare(strict_types=1);

use MattHodges\OohAlerting\Config;
use MattHodges\OohAlerting\Escalator;
use MattHodges\OohAlerting\JsonlAuditLog;
use MattHodges\OohAlerting\MockNotifier;
use MattHodges\OohAlerting\SqliteDedupStore;

if (!is_file(__DIR__ . '/vendor/autoload.php')) {
    fwrite(STDERR, "Run \"composer install\" first.\n");
    exit(1);
}
require __DIR__ . '/vendor/autoload.php';

$config = require __DIR__ . '/config.php';
assert($config instanceof Config);

// Start clean so every run prints the same thing. var/ is gitignored.
$stateDir = __DIR__ . '/var';
if (!is_dir($stateDir)) {
    mkdir($stateDir);
}
foreach (["{$stateDir}/demo.sqlite", "{$stateDir}/demo-audit.jsonl"] as $file) {
    if (is_file($file)) {
        unlink($file);
    }
}

$notifier = new MockNotifier(failures: ['tk-1006' => 1]);
$escalator = new Escalator(
    $config->businessHours(),
    $config->classifier(),
    new SqliteDedupStore("{$stateDir}/demo.sqlite", $config->dedupWindowSeconds, $config->claimLeaseSeconds),
    $notifier,
    new JsonlAuditLog("{$stateDir}/demo-audit.jsonl"),
    static function (string $problem): void {
        fwrite(STDERR, "warning: {$problem}\n");
    },
);

$tickets = [
    ['id' => 'tk-1001', 'client_id' => 'client-101', 'subject' => 'Billing question'],
    ['id' => 'tk-1002', 'client_id' => 'client-999', 'subject' => 'Server unreachable since 1am'],
    ['id' => 'tk-1003', 'client_id' => 'client-999', 'subject' => 'Test ticket - server down - please ignore'],
    ['id' => 'tk-1004', 'client_id' => 'client-999', 'subject' => 'Download link for my invoice'],
    ['id' => 'tk-1005', 'client_id' => 'client-330', 'subject' => 'Routine account query'],
    ['id' => 'tk-1006', 'client_id' => 'client-999', 'subject' => 'Checkout outage'],
    ['id' => 'tk-9001', 'client_id' => 'client-500', 'subject' => 'Routine question'],
    ['id' => 'tk-1007', 'subject' => 'No client id on this one'],
];

$polls = [
    'Wednesday afternoon, in hours' => ['2026-01-14 14:00', [$tickets[1]]],
    'Saturday night, first poll' => ['2026-01-17 02:00', $tickets],
    'Saturday night, five minutes later' => ['2026-01-17 02:05', $tickets],
];

foreach ($polls as $title => [$time, $batch]) {
    $now = new DateTimeImmutable($time, new DateTimeZone('Europe/London'));
    echo "{$title} ({$now->format('D j M Y H:i T')})\n";
    foreach ($batch as $ticket) {
        $decision = $escalator->process($ticket, $now);
        printf(
            "  %-8s %-21s %-9s %s\n",
            $decision->ticketId ?? '-',
            $decision->outcome->value,
            $decision->tier->value ?? '-',
            $decision->reason,
        );
    }
    echo "\n";
}

echo 'Mock pages sent: ' . implode(', ', array_column($notifier->sent(), 'ticket_id')) . "\n";
echo "Audit log: var/demo-audit.jsonl\n";
