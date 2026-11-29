<?php

declare(strict_types=1);

namespace App\Authentication\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangePassword implements Command
{
    public function __construct(
        public Uuid $userId,
        #[\SensitiveParameter]
        #[Assert\NotBlank, Assert\Length(min: 6, max: 4096)]
        public string $plainPassword,
    ) {}
}
