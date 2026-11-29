<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Catalog\Entity\Service;
use App\Catalog\Entity\ServiceGroup;
use App\Catalog\Exception\ServiceGroupNotFound;
use App\Catalog\Repository\ServiceGroupRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final readonly class CreateServiceHandler implements CommandHandler
{
    public function __construct(
        private ServiceGroupRepository $groups,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(CreateService $command): void
    {
        $group = $command->groupId === null ? null : $this->findGroup($command->groupId);

        $this->entityManager->persist(new Service($command->id, $command->name, $group));
    }

    private function findGroup(Uuid $groupId): ServiceGroup
    {
        return $this->groups->find($groupId) ?? throw new ServiceGroupNotFound($groupId);
    }
}
