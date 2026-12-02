<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Notification\Enum\ChannelType;
use App\Notification\Validator\ValidChannelConfig;
use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ValidChannelConfig]
final readonly class UpdateNotificationChannel implements Command
{
    /** @param array<string, mixed> $config its fields depend on the type */
    public function __construct(
        public Uuid $id,
        #[Assert\NotBlank(normalizer: 'trim'), Assert\Length(max: 100)]
        public string $name,
        public ChannelType $type,
        public array $config,
        public bool $enabled,
    ) {}
}
