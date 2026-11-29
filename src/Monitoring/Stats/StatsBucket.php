<?php

declare(strict_types=1);

namespace App\Monitoring\Stats;

/**
 * One bar of the uptime chart. Response times only count successful checks:
 * a timed-out check would report its timeout, not the service's speed.
 */
final readonly class StatsBucket
{
    public function __construct(
        public \DateTimeImmutable $from,
        public int $total,
        public int $ok,
        /** Between 0 and 1; null when nothing ran in this bucket, which is not the same as down. */
        public ?float $uptime,
        public ?int $avgMs,
        public ?int $p95Ms,
    ) {}
}
