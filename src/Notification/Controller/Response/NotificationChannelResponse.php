<?php

declare(strict_types=1);

namespace App\Notification\Controller\Response;

use App\Notification\Entity\NotificationChannel;
use App\Notification\Enum\ChannelType;
use Symfony\Component\Uid\Uuid;

final readonly class NotificationChannelResponse
{
    /** @param array<string, mixed> $config */
    public function __construct(
        public Uuid $id,
        public string $name,
        public ChannelType $type,
        public array $config,
        public bool $enabled,
    ) {}

    public static function fromEntity(NotificationChannel $channel): self
    {
        return new self(
            $channel->getId(),
            $channel->getName(),
            $channel->getType(),
            $channel->getConfig(),
            $channel->isEnabled(),
        );
    }
}
