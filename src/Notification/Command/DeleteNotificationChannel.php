<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;

/** A SendToChannel still queued for it is dropped by its handler. */
final readonly class DeleteNotificationChannel implements Command
{
    public function __construct(public Uuid $id) {}
}
