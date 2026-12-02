<?php

declare(strict_types=1);

namespace App\Shared\Bus\Async;

interface EventBus
{
    /**
     * Queues the event right away, even inside a command handler's transaction.
     * Dispatch it only once the changes it describes are committed.
     */
    public function dispatch(Event $event): void;
}
