<?php

declare(strict_types=1);

namespace App\Authentication\Command;

use App\Authentication\Enum\Role;
use App\Shared\Bus\Sync\Command;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateUser implements Command
{
    /** @param list<string> $roles */
    public function __construct(
        public Uuid $id,
        #[Assert\NotBlank, Assert\Email, Assert\Length(max: 180)]
        public string $email,
        #[\SensitiveParameter]
        #[Assert\NotBlank, Assert\Length(min: 6, max: 4096)]
        public string $plainPassword,
        #[Assert\All(
            [
                new Assert\Choice(callback: [Role::class, 'values'])]
        )]
        public array $roles = [],
    ) {}
}
