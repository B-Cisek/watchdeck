<?php

declare(strict_types=1);

namespace App\Monitoring\Enum;

/**
 * Each range keeps a fixed number of buckets, so the uptime bar has the same
 * number of bars whatever the range.
 */
enum StatsRange: string
{
    case DAY = '24h';
    case WEEK = '7d';
    case MONTH = '30d';
    case QUARTER = '90d';

    public function bucketSeconds(): int
    {
        return match ($this) {
            self::DAY => 30 * 60,
            self::WEEK => 4 * 3600,
            self::MONTH, self::QUARTER => 86400,
        };
    }

    public function bucketCount(): int
    {
        return match ($this) {
            self::DAY => 48,
            self::WEEK => 42,
            self::MONTH => 30,
            self::QUARTER => 90,
        };
    }
}
