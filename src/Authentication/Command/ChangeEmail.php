<?php

declare(strict_types=1);

namespace App\Authentication\Command;

use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class ChangeEmail implements Command
{
    public function __construct(
        public Uuid $userId,
        #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
        public string $email,
    ) {}
}
