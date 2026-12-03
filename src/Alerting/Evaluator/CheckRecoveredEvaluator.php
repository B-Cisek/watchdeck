<?php

declare(strict_types=1);

namespace App\Alerting\Evaluator;

use App\Alerting\Config\CheckRecoveredConfig;
use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\TriggerType;
use App\Monitoring\Event\CheckExecuted;
use App\Notification\Message\NotificationMessage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(index: TriggerType::CHECK_RECOVERED->value)]
final readonly class CheckRecoveredEvaluator implements CheckTriggerEvaluator
{
    public function evaluate(AlertRule $rule, object $config, CheckExecuted $event): ?NotificationMessage
    {
        \assert($config instanceof CheckRecoveredConfig);

        if (!$event->success || $event->previousConsecutiveFailures < $config->afterFailures) {
            return null;
        }

        $check = $rule->getCheck();
        \assert($check !== null);

        return new NotificationMessage(
            \sprintf('%s / %s znów działa', $check->getService()->getName(), $check->getName()),
            \sprintf(
                'Sukces o %s. Porażek z rzędu przed nim: %d.',
                $event->checkedAt->format('Y-m-d H:i:s'),
                $event->previousConsecutiveFailures,
            ),
        );
    }
}
