<?php

declare(strict_types=1);

namespace App\Shared\Bus\Async;

use Symfony\Component\Messenger\MessageBusInterface;

final readonly class MessengerEventBus implements EventBus
{
    public function __construct(private MessageBusInterface $eventBus) {}

    public function dispatch(Event $event): void
    {
        $this->eventBus->dispatch($event);
    }
}
