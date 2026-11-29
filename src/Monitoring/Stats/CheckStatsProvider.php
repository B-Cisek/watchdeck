<?php

declare(strict_types=1);

namespace App\Monitoring\Stats;

use App\Monitoring\Entity\Check;
use App\Monitoring\Enum\StatsRange;
use App\Monitoring\Repository\CheckResultRepository;
use Psr\Clock\ClockInterface;

final readonly class CheckStatsProvider
{
    public function __construct(
        private CheckResultRepository $results,
        private ClockInterface $clock,
    ) {}

    /**
     * Buckets are aligned to whole multiples of their width (in the app's time zone, UTC),
     * so the bars do not shift on every refresh. The last bucket is the current one.
     */
    public function forCheck(Check $check, StatsRange $range): CheckStats
    {
        $step = $range->bucketSeconds();
        $now = $this->clock->now()->getTimestamp();
        $currentStart = intdiv($now, $step) * $step;
        $from = $this->at($currentStart - ($range->bucketCount() - 1) * $step);
        $to = $this->at($currentStart + $step);

        $rows = $this->results->aggregate($check, $from, $to, $step);

        $buckets = [];
        $total = $ok = $timed = $sumMs = 0;

        for ($start = $from; $start < $to; $start = $start->modify(sprintf('+%d seconds', $step))) {
            $row = $rows[$start->format('Y-m-d H:i:s')] ?? null;

            if ($row === null) {
                $buckets[] = new StatsBucket($start, 0, 0, null, null, null);

                continue;
            }

            $buckets[] = new StatsBucket(
                $start,
                $row['total'],
                $row['ok'],
                $row['ok'] / $row['total'],
                $row['timed'] > 0 ? (int) round($row['sumMs'] / $row['timed']) : null,
                $row['p95Ms'] === null ? null : (int) round($row['p95Ms']),
            );

            $total += $row['total'];
            $ok += $row['ok'];
            $timed += $row['timed'];
            $sumMs += $row['sumMs'];
        }

        return new CheckStats(
            $range,
            $step,
            $from,
            $to,
            $total,
            $ok,
            $total > 0 ? $ok / $total : null,
            $timed > 0 ? (int) round($sumMs / $timed) : null,
            $buckets,
        );
    }

    private function at(int $timestamp): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@'.$timestamp)->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
