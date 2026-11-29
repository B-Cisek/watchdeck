<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\Stats;

use App\Monitoring\Entity\Check;
use App\Monitoring\Entity\CheckResult;
use App\Monitoring\Enum\StatsRange;
use App\Monitoring\Runner\CheckOutcome;
use App\Monitoring\Stats\CheckStatsProvider;
use App\Tests\Monitoring\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * @internal
 *
 * @coversNothing
 */
final class CheckStatsProviderTest extends DatabaseTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-11-29 12:10:00';

    protected function setUp(): void
    {
        parent::setUp();
        self::mockTime(new \DateTimeImmutable(self::NOW));
    }

    public function test_buckets_are_aligned_and_end_with_the_current_one(): void
    {
        $stats = $this->provider()->forCheck($this->check(), StatsRange::DAY);

        self::assertCount(48, $stats->buckets);
        self::assertSame(1800, $stats->bucketSeconds);
        self::assertEquals(new \DateTimeImmutable('2026-11-28 12:30:00'), $stats->from);
        self::assertEquals(new \DateTimeImmutable('2026-11-29 12:30:00'), $stats->to);
        self::assertEquals(new \DateTimeImmutable('2026-11-29 12:00:00'), $stats->buckets[47]->from);
    }

    #[TestWith([StatsRange::WEEK, 42, '2026-11-22 16:00:00'])]
    #[TestWith([StatsRange::MONTH, 30, '2026-10-31 00:00:00'])]
    #[TestWith([StatsRange::QUARTER, 90, '2026-09-01 00:00:00'])]
    public function test_each_range_has_its_own_bucket_count(StatsRange $range, int $count, string $from): void
    {
        $stats = $this->provider()->forCheck($this->check(), $range);

        self::assertCount($count, $stats->buckets);
        self::assertEquals(new \DateTimeImmutable($from), $stats->from);
    }

    public function test_check_without_results_has_empty_buckets_not_down_ones(): void
    {
        $stats = $this->provider()->forCheck($this->check(), StatsRange::DAY);

        self::assertSame(0, $stats->total);
        self::assertNull($stats->uptime);
        self::assertNull($stats->avgMs);
        foreach ($stats->buckets as $bucket) {
            self::assertSame(0, $bucket->total);
            self::assertNull($bucket->uptime);
            self::assertNull($bucket->avgMs);
            self::assertNull($bucket->p95Ms);
        }
    }

    public function test_failures_lower_uptime_but_not_response_time(): void
    {
        $check = $this->check();
        $this->record($check, '2026-11-29 12:01:00', true, 100);
        $this->record($check, '2026-11-29 12:02:00', true, 200);
        $this->record($check, '2026-11-29 12:03:00', true, 300);
        // A timeout reports its timeout, not the service's speed.
        $this->record($check, '2026-11-29 12:04:00', false, 5000);

        $stats = $this->provider()->forCheck($check, StatsRange::DAY);
        $current = $stats->buckets[47];

        self::assertSame(4, $current->total);
        self::assertSame(3, $current->ok);
        self::assertSame(0.75, $current->uptime);
        self::assertSame(200, $current->avgMs);
        self::assertSame(290, $current->p95Ms);
    }

    public function test_results_land_in_their_own_bucket(): void
    {
        $check = $this->check();
        $this->record($check, '2026-11-29 11:29:59', true, 10);
        $this->record($check, '2026-11-29 11:30:00', false, 5000);
        $this->record($check, '2026-11-29 11:59:59', true, 30);

        $buckets = $this->provider()->forCheck($check, StatsRange::DAY)->buckets;

        self::assertSame([1, 1], [$buckets[45]->total, $buckets[45]->ok]);
        self::assertSame([2, 1], [$buckets[46]->total, $buckets[46]->ok]);
        self::assertSame(30, $buckets[46]->avgMs);
        self::assertSame(0, $buckets[47]->total);
    }

    public function test_results_outside_the_range_or_of_other_checks_are_left_out(): void
    {
        $check = $this->check();
        $other = $this->check();
        $this->record($check, '2026-11-28 12:29:59', false, 10); // just before the first bucket
        $this->record($other, '2026-11-29 12:01:00', false, 10);
        $this->record($check, '2026-11-29 12:01:00', true, 10);

        $stats = $this->provider()->forCheck($check, StatsRange::DAY);

        self::assertSame(1, $stats->total);
        self::assertSame(1.0, $stats->uptime);
    }

    public function test_range_totals_weight_buckets_by_their_number_of_checks(): void
    {
        $check = $this->check();
        // One failure out of one, then three successes out of three: 75%, not the 50% of averaging the bars.
        $this->record($check, '2026-11-29 10:00:00', false, 5000);
        $this->record($check, '2026-11-29 11:00:00', true, 100);
        $this->record($check, '2026-11-29 11:01:00', true, 100);
        $this->record($check, '2026-11-29 12:00:00', true, 400);

        $stats = $this->provider()->forCheck($check, StatsRange::DAY);

        self::assertSame(4, $stats->total);
        self::assertSame(3, $stats->ok);
        self::assertSame(0.75, $stats->uptime);
        self::assertSame(200, $stats->avgMs);
    }

    private function provider(): CheckStatsProvider
    {
        return self::getContainer()->get(CheckStatsProvider::class);
    }

    private function check(): Check
    {
        return $this->persistCheck(['url' => 'https://shop.com']);
    }

    private function record(Check $check, string $at, bool $success, int $durationMs): void
    {
        $this->entityManager->persist(CheckResult::fromOutcome(
            $check,
            new CheckOutcome($success, $durationMs, $success ? null : 'timeout'),
            new \DateTimeImmutable($at),
        ));
        $this->entityManager->flush();
    }
}
