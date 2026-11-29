<?php

declare(strict_types=1);

namespace App\Authentication\Command;

use App\Authentication\Entity\User;
use App\Authentication\Exception\UserNotFound;
use App\Authentication\Repository\UserRepository;
use App\Shared\Bus\CommandHandler;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class ChangePasswordHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $users,
        private PasswordHasherFactoryInterface $hasher,
    ) {}

    public function __invoke(ChangePassword $command): void
    {
        $user = $this->users->find($command->userId) ?? throw new UserNotFound($command->userId);

        $user->changePassword(
            $this->hasher->getPasswordHasher(User::class)->hash($command->plainPassword),
        );
    }
}
