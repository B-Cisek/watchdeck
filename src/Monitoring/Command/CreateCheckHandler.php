<?php

declare(strict_types=1);

namespace App\Monitoring\Command;

use App\Catalog\Exception\ServiceNotFound;
use App\Catalog\Repository\ServiceRepository;
use App\Monitoring\Config\CheckConfigFactory;
use App\Monitoring\Entity\Check;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CreateCheckHandler implements CommandHandler
{
    public function __construct(
        private ServiceRepository $services,
        private CheckConfigFactory $configFactory,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(CreateCheck $command): void
    {
        $service = $this->services->find($command->serviceId) ?? throw new ServiceNotFound($command->serviceId);

        $check = new Check(
            $command->id,
            $service,
            $command->name,
            $command->type,
            get_object_vars($this->configFactory->create($command->type, $command->config)),
            $command->intervalSeconds,
            $command->timeoutSeconds,
        );
        $check->setEnabled($command->enabled);

        $this->entityManager->persist($check);
    }
}
