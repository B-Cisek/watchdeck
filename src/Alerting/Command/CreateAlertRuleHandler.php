<?php

declare(strict_types=1);

namespace App\Alerting\Command;

use App\Alerting\Config\AlertRuleConfigFactory;
use App\Alerting\Entity\AlertRule;
use App\Catalog\Exception\ServiceNotFound;
use App\Catalog\Repository\ServiceRepository;
use App\Shared\Bus\CommandHandler;
use Doctrine\ORM\EntityManagerInterface;

final readonly class CreateAlertRuleHandler implements CommandHandler
{
    public function __construct(
        private ServiceRepository $services,
        private AlertRuleSubjects $subjects,
        private AlertRuleConfigFactory $configFactory,
        private EntityManagerInterface $entityManager,
    ) {}

    public function __invoke(CreateAlertRule $command): void
    {
        $service = $this->services->find($command->serviceId) ?? throw new ServiceNotFound($command->serviceId);

        $rule = new AlertRule(
            $command->id,
            $service,
            $command->trigger,
            // Saved as the config object sees it, so only known, validated fields reach the database.
            get_object_vars($this->configFactory->create($command->trigger, $command->config)),
            $this->subjects->channels($command->channelIds),
            check: $this->subjects->check($command->checkId),
            logSource: $this->subjects->logSource($command->logSourceId),
            cooldownSeconds: $command->cooldownSeconds,
            enabled: $command->enabled,
        );

        $this->entityManager->persist($rule);
    }
}
