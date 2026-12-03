<?php

declare(strict_types=1);

namespace App\Alerting\Config;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CheckFailedConfig
{
    public function __construct(
        /** Failures in a row that send the alert; one alert per run of failures. */
        #[Assert\Range(min: 1, max: 100)]
        public int $failures = 3,
    ) {}
}
