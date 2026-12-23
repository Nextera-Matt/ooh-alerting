<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

/**
 * The tier a ticket falls into, or null if it should not page, and why.
 */
final readonly class Classification
{
    public function __construct(
        public ?Tier $tier,
        public string $reason,
    ) {
    }
}
