<?php

declare(strict_types=1);

namespace App\Monitoring\Controller\Request;

use App\Monitoring\Enum\CheckType;

/** Validated on CreateCheck / UpdateCheck. */
final readonly class CheckRequest
{
    /** @param array<string, mixed> $config its fields depend on the type */
    public function __construct(
        public string $name,
        public CheckType $type,
        public array $config,
        public int $intervalSeconds = 60,
        public int $timeoutSeconds = 5,
        /** A paused check is kept but not run. */
        public bool $enabled = true,
    ) {}
}
