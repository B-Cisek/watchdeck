<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Notification\Config\ChannelConfigFactory;
use App\Notification\Entity\NotificationChannel;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CreateNotificationChannelHandler implements CommandHandler
{
    public function __construct(
        private ChannelConfigFactory $configFactory,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(CreateNotificationChannel $command): void
    {
        $channel = new NotificationChannel(
            $command->id,
            $command->name,
            $command->type,
            // Saved as the config object sees it, so only known, validated fields reach the database.
            get_object_vars($this->configFactory->create($command->type, $command->config)),
        );

        if (!$command->enabled) {
            $channel->disable();
        }

        $this->entityManager->persist($channel);
    }
}
