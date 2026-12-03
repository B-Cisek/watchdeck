<?php

declare(strict_types=1);

namespace App\Alerting\Command;

use App\Alerting\Config\AlertRuleConfigFactory;
use App\Alerting\Exception\AlertRuleNotFound;
use App\Alerting\Repository\AlertRuleRepository;
use App\Shared\Bus\CommandHandler;

final readonly class UpdateAlertRuleHandler implements CommandHandler
{
    public function __construct(
        private AlertRuleRepository $rules,
        private AlertRuleSubjects $subjects,
        private AlertRuleConfigFactory $configFactory,
    ) {}

    public function __invoke(UpdateAlertRule $command): void
    {
        $rule = $this->rules->find($command->id) ?? throw new AlertRuleNotFound($command->id);

        $rule->update(
            $command->trigger,
            get_object_vars($this->configFactory->create($command->trigger, $command->config)),
            $this->subjects->channels($command->channelIds),
            $this->subjects->check($command->checkId),
            $this->subjects->logSource($command->logSourceId),
            $command->cooldownSeconds,
            $command->enabled,
        );
    }
}
