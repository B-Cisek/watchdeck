<?php

declare(strict_types=1);

namespace App\Alerting\Config;

/** A log trigger that fires after so many matching lines within a window. */
interface CountsOccurrences
{
    /** Matching lines that send the alert. */
    public int $occurrences { get; }

    /** The lines must fall within this many seconds of the first one; null when occurrences is 1. */
    public ?int $windowSeconds { get; }
}
