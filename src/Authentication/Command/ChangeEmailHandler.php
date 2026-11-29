<?php

declare(strict_types=1);

namespace App\Authentication\Command;

use App\Authentication\Entity\User;
use App\Authentication\Exception\UserAlreadyExists;
use App\Authentication\Exception\UserNotFound;
use App\Authentication\Repository\UserRepository;
use App\Shared\Bus\CommandHandler;

final readonly class ChangeEmailHandler implements CommandHandler
{
    public function __construct(private UserRepository $users) {}

    public function __invoke(ChangeEmail $command): void
    {
        $user = $this->users->find($command->userId) ?? throw new UserNotFound($command->userId);
        $email = User::normalizeEmail($command->email);

        $owner = $this->users->findOneBy(['email' => $email]);
        // The user's own current address is not a conflict.
        if ($owner !== null && !$owner->getId()->equals($user->getId())) {
            throw new UserAlreadyExists($email);
        }

        $user->changeEmail($email);
    }
}
