<?php

declare(strict_types=1);

namespace App\Notification\Sender;

use App\Notification\Message\NotificationMessage;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag(name: 'notification_channel')]
interface ChannelSender
{
    public function send(object $config, NotificationMessage $message): void;
}
