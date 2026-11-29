<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Catalog\Exception\ServiceGroupNotFound;
use App\Catalog\Repository\ServiceGroupRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DeleteServiceGroupHandler implements CommandHandler
{
    public function __construct(
        private ServiceGroupRepository $groups,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(DeleteServiceGroup $command): void
    {
        $group = $this->groups->find($command->id) ?? throw new ServiceGroupNotFound($command->id);
        $this->entityManager->remove($group);
    }
}
