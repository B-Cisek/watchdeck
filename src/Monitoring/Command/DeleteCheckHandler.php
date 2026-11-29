<?php

declare(strict_types=1);

namespace App\Monitoring\Command;

use App\Monitoring\Exception\CheckNotFound;
use App\Monitoring\Repository\CheckRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DeleteCheckHandler implements CommandHandler
{
    public function __construct(
        private CheckRepository $checks,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(DeleteCheck $command): void
    {
        $check = $this->checks->find($command->id) ?? throw new CheckNotFound($command->id);
        $this->entityManager->remove($check);
    }
}
