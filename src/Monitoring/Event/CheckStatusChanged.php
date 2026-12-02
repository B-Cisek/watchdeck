<?php

declare(strict_types=1);

namespace App\Monitoring\Event;

use App\Monitoring\Enum\CheckStatus;
use App\Shared\Bus\Async\Event;
use Symfony\Component\Uid\Uuid;

final readonly class CheckStatusChanged implements Event
{
    public function __construct(
        public Uuid $checkId,
        public Uuid $serviceId,
        public string $checkName,
        public string $serviceName,
        public CheckStatus $previous,
        public CheckStatus $current,
        public \DateTimeImmutable $changedAt,
    ) {}
}
