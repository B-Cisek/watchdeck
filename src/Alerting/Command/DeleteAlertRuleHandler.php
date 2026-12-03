<?php

declare(strict_types=1);

namespace App\Alerting\Command;

use App\Alerting\Exception\AlertRuleNotFound;
use App\Alerting\Repository\AlertRuleRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DeleteAlertRuleHandler implements CommandHandler
{
    public function __construct(
        private AlertRuleRepository $rules,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(DeleteAlertRule $command): void
    {
        $rule = $this->rules->find($command->id) ?? throw new AlertRuleNotFound($command->id);
        $this->entityManager->remove($rule);
    }
}
