<?php

declare(strict_types=1);

namespace App\Monitoring\Message;

use Symfony\Component\Uid\Uuid;

final readonly class RunCheck
{
    public function __construct(
        public Uuid $checkId,
        public \DateTimeImmutable $scheduledAt,
    ) {}
}
