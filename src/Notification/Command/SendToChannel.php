<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Notification\Message\NotificationMessage;
use App\Shared\Bus\Async\Command;
use Symfony\Component\Uid\Uuid;

/**
 * One command per channel, so a failing channel is retried on its own
 * and the others do not get the message twice.
 */
final readonly class SendToChannel implements Command
{
    public function __construct(
        public Uuid $channelId,
        public NotificationMessage $message,
    ) {}
}
