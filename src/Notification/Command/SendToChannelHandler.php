<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Notification\Config\ChannelConfigFactory;
use App\Notification\Repository\NotificationChannelRepository;
use App\Notification\Sender\NotificationDispatcher;
use App\Shared\Bus\CommandHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class SendToChannelHandler implements CommandHandler
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private ChannelConfigFactory $configFactory,
        private NotificationDispatcher $dispatcher,
    ) {}

    public function __invoke(SendToChannel $command): void
    {
        $channel = $this->channels->find($command->channelId);

        if ($channel === null || !$channel->isEnabled()) {
            return;
        }

        try {
            $config = $this->configFactory->create($channel->getType(), $channel->getConfig());
        } catch (SerializerException|ValidationFailedException $e) {
            // A wrong value, or a field missing, unknown or of the wrong type: a retry would fail
            // the same way, so send it straight to the failure transport.
            throw new UnrecoverableMessageHandlingException(\sprintf('Notification channel %s has an invalid config.', $channel->getId()), previous: $e);
        }

        // A transport error is thrown on, so Messenger retries this channel.
        $this->dispatcher->dispatch($channel->getType(), $config, $command->message);
    }
}
