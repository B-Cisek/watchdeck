<?php

declare(strict_types=1);

namespace App\Notification\Sender;

use App\Notification\Enum\ChannelType;
use App\Notification\Message\NotificationMessage;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

final readonly class NotificationDispatcher
{
    public function __construct(
        #[AutowireLocator('notification_channel')]
        private readonly ContainerInterface $senders,
    ) {}

    public function dispatch(ChannelType $type, object $config, NotificationMessage $message): void
    {
        if (!$this->senders->has($type->value)) {
            throw new \InvalidArgumentException("Brak nadawcy dla: {$type->value}");
        }

        $this->senders->get($type->value)->send($config, $message);
    }
}
