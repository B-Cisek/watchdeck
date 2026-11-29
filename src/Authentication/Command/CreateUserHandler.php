<?php

declare(strict_types=1);

namespace App\Authentication\Command;

use App\Authentication\Entity\User;
use App\Authentication\Exception\UserAlreadyExists;
use App\Authentication\Repository\UserRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;

final readonly class CreateUserHandler implements CommandHandler
{
    public function __construct(
        private UserRepository $repository,
        private PasswordHasherFactoryInterface $hasher,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(CreateUser $command): void
    {
        $email = User::normalizeEmail($command->email);

        if ($this->repository->findOneBy(['email' => $email]) !== null) {
            throw new UserAlreadyExists($email);
        }

        $password = $this->hasher->getPasswordHasher(User::class)->hash($command->plainPassword);
        $roles = array_values(array_unique([...$command->roles, 'ROLE_USER']));

        $this->entityManager->persist(
            new User(
                id: $command->id,
                email: $email,
                password: $password,
                roles: $roles
            )
        );
    }
}
