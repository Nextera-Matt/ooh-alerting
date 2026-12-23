<?php

declare(strict_types=1);

namespace MattHodges\OohAlerting;

enum Outcome: string
{
    case Paged = 'paged';
    case PageFailed = 'page_failed';
    case SuppressedDuplicate = 'suppressed_duplicate';
    case NotEscalated = 'not_escalated';
    case InvalidTicket = 'invalid_ticket';
}
