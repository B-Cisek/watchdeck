<?php

declare(strict_types=1);

namespace App\Authentication\Console;

use App\Authentication\Command\CreateUser;
use App\Authentication\Entity\User;
use App\Authentication\Exception\UserAlreadyExists;
use App\Shared\Bus\Sync\CommandBus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Ask;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\ValidationFailedException;
use Symfony\Component\Uid\Uuid;

#[AsCommand(
    name: 'app:user:create',
    description: 'Create user',
)]
final readonly class CreateUserCommand
{
    public function __construct(private CommandBus $commandBus) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('User email'), Ask('Email')]
        string $email,
        #[Argument('User password'), Ask('Password', hidden: true)]
        string $password,
    ): int {
        // validate and report the address that will actually be stored
        $email = User::normalizeEmail($email);

        try {
            $this->commandBus->dispatch(new CreateUser(
                id: Uuid::v7(),
                email: $email,
                plainPassword: $password,
            ));

            $io->success(sprintf('User "%s" created.', $email));

            return Command::SUCCESS;
        } catch (ValidationFailedException $e) {
            foreach ($e->getViolations() as $violation) {
                $io->error(sprintf('%s: %s', $violation->getPropertyPath(), $violation->getMessage()));
            }

            return Command::FAILURE;
        } catch (UserAlreadyExists $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
    }
}
