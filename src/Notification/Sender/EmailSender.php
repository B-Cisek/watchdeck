<?php

declare(strict_types=1);

namespace App\Notification\Sender;

use App\Notification\Config\EmailChannelConfig;
use App\Notification\Enum\ChannelType;
use App\Notification\Message\NotificationMessage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;

/**
 * The "from" address comes from framework.mailer.envelope.sender.
 */
#[AsTaggedItem(index: ChannelType::EMAIL->value)]
final readonly class EmailSender implements ChannelSender
{
    public function __construct(
        private NotifierInterface $notifier,
    ) {}

    public function send(object $config, NotificationMessage $message): void
    {
        \assert($config instanceof EmailChannelConfig);

        $notification = new Notification($message->subject, ['email'])
            ->content($message->content)
        ;

        $this->notifier->send($notification, new Recipient($config->address));
    }
}
