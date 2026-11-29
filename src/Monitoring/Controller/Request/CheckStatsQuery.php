<?php

declare(strict_types=1);

namespace App\Monitoring\Controller\Request;

use App\Monitoring\Enum\StatsRange;

final readonly class CheckStatsQuery
{
    public function __construct(
        public StatsRange $range = StatsRange::DAY,
    ) {}
}
