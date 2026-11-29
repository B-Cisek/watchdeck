<?php

declare(strict_types=1);

namespace App\Logs\Controller\Query;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class LogLinesQuery
{
    public function __construct(
        #[Assert\Range(min: 1, max: 1000)]
        public int $limit = 500,
        /** id of the oldest line the front already has, for "load older" */
        #[Assert\Positive]
        public ?int $before = null,
    ) {}
}
