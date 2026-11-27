<?php

declare(strict_types=1);

namespace App\Shared\Bus\Async;

use Symfony\Component\Messenger\MessageBusInterface;

/** Only queues the command: the handler runs later in the worker, so its failures never reach the caller. */
final readonly class MessengerCommandBus implements CommandBus
{
    public function __construct(private MessageBusInterface $commandAsyncBus) {}

    public function dispatch(Command $command): void
    {
        $this->commandAsyncBus->dispatch($command);
    }
}
