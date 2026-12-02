<?php

declare(strict_types=1);

namespace App\Notification\EventListener;

use App\Monitoring\Event\CheckStatusChanged;
use App\Shared\Bus\EventHandler;

final readonly class SendNotification implements EventHandler
{
    public function __invoke(CheckStatusChanged $event): void
    {
        // TODO: dispatch a SendToChannel for every enabled NotificationChannel.
    }
}
