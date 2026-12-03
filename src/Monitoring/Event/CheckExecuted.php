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
        /** After this run: 0 on a success. */
        public int $consecutiveFailures,
        /** Before this run, so a success can tell how long the check was failing. */
        public int $previousConsecutiveFailures,
        public ?string $error,
    ) {}
}
