<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

use DateTimeInterface;
use RuntimeException;

/**
 * Appends one JSON object per decision to a file. Existing lines are never
 * rewritten. "at" is the time the ticket was evaluated for, not the write time.
 */
final readonly class JsonlAuditLog implements AuditLog
{
    public function __construct(private string $path)
    {
    }

    public function record(Decision $decision): void
    {
        $line = json_encode([
            'at' => $decision->at->format(DateTimeInterface::ATOM),
            'ticket_id' => $decision->ticketId,
            'outcome' => $decision->outcome->value,
            'tier' => $decision->tier?->value,
            'reason' => $decision->reason,
        ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

        // The PHP warning is silenced because the exception below replaces it.
        if (@file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) !== strlen($line)) {
            throw new RuntimeException("could not append to audit log {$this->path}");
        }
    }
}
