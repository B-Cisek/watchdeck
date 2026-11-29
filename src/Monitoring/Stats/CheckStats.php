<?php

declare(strict_types=1);

namespace App\Monitoring\Stats;

use App\Monitoring\Enum\StatsRange;

final readonly class CheckStats
{
    /** @param list<StatsBucket> $buckets oldest first; the last one is still in progress */
    public function __construct(
        public StatsRange $range,
        public int $bucketSeconds,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $to,
        public int $total,
        public int $ok,
        /** Weighted by the number of checks, not an average of the buckets' uptimes. */
        public ?float $uptime,
        public ?int $avgMs,
        public array $buckets,
    ) {}
}
