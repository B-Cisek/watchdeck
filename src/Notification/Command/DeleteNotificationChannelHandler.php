<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Notification\Exception\NotificationChannelNotFound;
use App\Notification\Repository\NotificationChannelRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DeleteNotificationChannelHandler implements CommandHandler
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(DeleteNotificationChannel $command): void
    {
        $channel = $this->channels->find($command->id) ?? throw new NotificationChannelNotFound($command->id);
        $this->entityManager->remove($channel);
    }
}
