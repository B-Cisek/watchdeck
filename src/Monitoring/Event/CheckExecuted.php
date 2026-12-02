<?php

declare(strict_types=1);

namespace App\Monitoring\Event;

use App\Shared\Bus\Async\Event;
use Symfony\Component\Uid\Uuid;

final readonly class CheckExecuted implements Event
{
    public function __construct(
        public Uuid $checkId,
        public Uuid $serviceId,
        public bool $success,
        public ?int $durationMs,
        public \DateTimeImmutable $checkedAt,
    ) {}
}
