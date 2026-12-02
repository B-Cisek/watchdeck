<?php

declare(strict_types=1);

namespace App\Notification\Exception;

use App\Shared\Exception\NotFoundException;
use Symfony\Component\Uid\Uuid;

final class NotificationChannelNotFound extends NotFoundException
{
    public function __construct(
        public readonly Uuid $channelId,
    ) {
        parent::__construct('Notification channel not found.');
    }
}
