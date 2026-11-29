<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Catalog\Exception\ServiceNotFound;
use App\Catalog\Repository\ServiceRepository;
use App\Shared\Bus\CommandHandler;

final readonly class RenameServiceHandler implements CommandHandler
{
    public function __construct(private ServiceRepository $services) {}

    public function __invoke(RenameService $command): void
    {
        $service = $this->services->find($command->id) ?? throw new ServiceNotFound($command->id);
        $service->setName($command->name);
    }
}
