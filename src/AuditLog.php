<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

interface AuditLog
{
    /**
     * Records a decision, or throws if it could not be written.
     */
    public function record(Decision $decision): void;
}
