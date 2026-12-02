<?php

declare(strict_types=1);

namespace App\Notification\Command;

use App\Notification\Config\ChannelConfigFactory;
use App\Notification\Exception\NotificationChannelNotFound;
use App\Notification\Repository\NotificationChannelRepository;
use App\Shared\Bus\CommandHandler;

final readonly class UpdateNotificationChannelHandler implements CommandHandler
{
    public function __construct(
        private NotificationChannelRepository $channels,
        private ChannelConfigFactory $configFactory,
    ) {}

    public function __invoke(UpdateNotificationChannel $command): void
    {
        $channel = $this->channels->find($command->id) ?? throw new NotificationChannelNotFound($command->id);

        $channel
            ->setName($command->name)
            ->setType($command->type)
            ->setConfig(get_object_vars($this->configFactory->create($command->type, $command->config)))
        ;

        $command->enabled ? $channel->enable() : $channel->disable();
    }
}
