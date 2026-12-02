<?php

declare(strict_types=1);

namespace App\Notification\Sender;

use App\Notification\Config\DiscordChannelConfig;
use App\Notification\Enum\ChannelType;
use App\Notification\Message\NotificationMessage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Transport;

#[AsTaggedItem(index: ChannelType::DISCORD->value)]
final readonly class DiscordSender implements ChannelSender
{
    public function __construct(
        #[Autowire(service: 'chatter.transport_factory')]
        private Transport $transports,
    ) {}

    public function send(object $config, NotificationMessage $message): void
    {
        \assert($config instanceof DiscordChannelConfig);

        [$id, $token] = array_slice(explode('/', $config->webhookUrl), -2);

        $this->transports
            ->fromString(sprintf('discord://%s@default?webhook_id=%s', $token, $id))
            ->send(new ChatMessage(\sprintf("**%s**\n%s", $message->subject, $message->content)))
        ;
    }
}
