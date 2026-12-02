<?php

declare(strict_types=1);

namespace App\Notification\Config;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class EmailChannelConfig
{
    public function __construct(
        #[Assert\NotBlank, Assert\Email]
        public string $address,
    ) {}
}
