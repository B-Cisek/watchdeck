<?php

declare(strict_types=1);

namespace App\Alerting\Config;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CheckRecoveredConfig
{
    public function __construct(
        /** A success after fewer failures in a row than this is not a recovery. */
        #[Assert\Range(min: 1, max: 100)]
        public int $afterFailures = 1,
    ) {}
}
