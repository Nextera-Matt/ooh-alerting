<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

enum Tier: string
{
    case Vip = 'vip';
    case Priority = 'priority';
    case Watched = 'watched';
    case Keyword = 'keyword';
}
