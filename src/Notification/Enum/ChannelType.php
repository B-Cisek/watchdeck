<?php

declare(strict_types=1);

namespace App\Notification\Enum;

use App\Notification\Config\DiscordChannelConfig;
use App\Notification\Config\EmailChannelConfig;

enum ChannelType: string
{
    case EMAIL = 'email';
    case DISCORD = 'discord';

    public function configClass(): string
    {
        return match ($this) {
            self::EMAIL => EmailChannelConfig::class,
            self::DISCORD => DiscordChannelConfig::class
        };
    }
}
