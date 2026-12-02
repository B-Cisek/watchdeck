<?php

declare(strict_types=1);

namespace App\Notification\Config;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class DiscordChannelConfig
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('#^https://discord\.com/api/webhooks/\d+/[\w-]+$#')]
        public string $webhookUrl,
    ) {}
}
