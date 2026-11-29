<?php

declare(strict_types=1);

namespace App\Monitoring\Command;

use App\Monitoring\Config\CheckConfigFactory;
use App\Monitoring\Exception\CheckNotFound;
use App\Monitoring\Repository\CheckRepository;
use App\Shared\Bus\CommandHandler;

final readonly class UpdateCheckHandler implements CommandHandler
{
    public function __construct(
        private CheckRepository $checks,
        private CheckConfigFactory $configFactory,
    ) {}

    public function __invoke(UpdateCheck $command): void
    {
        $check = $this->checks->find($command->id) ?? throw new CheckNotFound($command->id);

        $check->update(
            $command->name,
            $command->type,
            get_object_vars($this->configFactory->create($command->type, $command->config)),
            $command->intervalSeconds,
            $command->timeoutSeconds,
        );
        $check->setEnabled($command->enabled);
    }
}
