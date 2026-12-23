<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting\Tests;

use MattHodges\OohAlerting\DedupStore;
use MattHodges\OohAlerting\Tests\Support\InMemoryDedupStore;

final class InMemoryDedupStoreTest extends DedupStoreContract
{
    protected function store(): DedupStore
    {
        return new InMemoryDedupStore();
    }
}
