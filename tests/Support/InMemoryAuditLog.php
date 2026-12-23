<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests\Support;

use MattHodges\OohAlerting\AuditLog;
use MattHodges\OohAlerting\Decision;
use RuntimeException;

final class InMemoryAuditLog implements AuditLog
{
    /** @var list<Decision> */
    public array $decisions = [];

    public bool $broken = false;

    public function record(Decision $decision): void
    {
        if ($this->broken) {
            throw new RuntimeException('disk full');
        }

        $this->decisions[] = $decision;
    }
}
