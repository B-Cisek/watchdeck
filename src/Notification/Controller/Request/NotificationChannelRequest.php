<?php

declare(strict_types=1);

namespace App\Notification\Controller\Request;

use App\Notification\Enum\ChannelType;

/** Validated on CreateNotificationChannel / UpdateNotificationChannel. */
final readonly class NotificationChannelRequest
{
    /** @param array<string, mixed> $config its fields depend on the type */
    public function __construct(
        public string $name,
        public ChannelType $type,
        public array $config,
        /** A disabled channel is kept but gets no notifications. */
        public bool $enabled = true,
    ) {}
}
