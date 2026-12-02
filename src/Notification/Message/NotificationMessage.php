<?php

declare(strict_types=1);

namespace App\Notification\Message;

/**
 * What to say, the same for every channel. Each sender lays it out its own way.
 */
final readonly class NotificationMessage
{
    public function __construct(
        public string $subject,
        public string $content,
    ) {}
}
