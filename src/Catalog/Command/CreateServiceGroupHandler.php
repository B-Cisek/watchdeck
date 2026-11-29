<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Catalog\Entity\ServiceGroup;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CreateServiceGroupHandler implements CommandHandler
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function __invoke(CreateServiceGroup $command): void
    {
        $this->entityManager->persist(new ServiceGroup($command->id, $command->name));
    }
}
