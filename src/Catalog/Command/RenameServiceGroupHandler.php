<?php

declare(strict_types=1);

namespace App\Catalog\Command;

use App\Catalog\Exception\ServiceGroupNotFound;
use App\Catalog\Repository\ServiceGroupRepository;
use App\Shared\Bus\CommandHandler;

final readonly class RenameServiceGroupHandler implements CommandHandler
{
    public function __construct(private ServiceGroupRepository $groups) {}

    public function __invoke(RenameServiceGroup $command): void
    {
        $group = $this->groups->find($command->id) ?? throw new ServiceGroupNotFound($command->id);
        $group->setName($command->name);
    }
}
