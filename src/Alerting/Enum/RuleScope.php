<?php

declare(strict_types=1);

namespace App\Alerting\Enum;

/** What a rule watches: one check, or the logs of a container (or of every container of the service). */
enum RuleScope: string
{
    case CHECK = 'check';
    case CONTAINER = 'container';
}
