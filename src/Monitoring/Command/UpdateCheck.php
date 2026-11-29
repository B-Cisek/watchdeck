<?php

declare(strict_types=1);

namespace App\Monitoring\Command;

use App\Monitoring\Enum\CheckType;
use App\Monitoring\Validator\ValidCheckConfig;
use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/** The service stays: a check is moved by creating it again. */
#[ValidCheckConfig]
final readonly class UpdateCheck implements Command
{
    /** @param array<string, mixed> $config its fields depend on the type */
    public function __construct(
        public Uuid $id,
        #[Assert\NotBlank(normalizer: 'trim'), Assert\Length(max: 100)]
        public string $name,
        public CheckType $type,
        public array $config,
        #[Assert\Range(min: 10, max: 86400)]
        public int $intervalSeconds,
        #[Assert\Range(min: 1, max: 60)]
        public int $timeoutSeconds,
        /** A paused check is kept but not run. */
        public bool $enabled,
    ) {}
}
