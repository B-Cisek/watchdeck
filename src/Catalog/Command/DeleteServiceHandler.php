<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Catalog\Exception\ServiceNotFound;
use App\Catalog\Repository\ServiceRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DeleteServiceHandler implements CommandHandler
{
    public function __construct(
        private ServiceRepository $services,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(DeleteService $command): void
    {
        $service = $this->services->find($command->id) ?? throw new ServiceNotFound($command->id);
        $this->entityManager->remove($service);
    }
}
