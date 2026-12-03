<?php

declare(strict_types=1);

namespace App\Alerting\Evaluator;

use App\Alerting\Config\CheckFailedConfig;
use App\Alerting\Entity\AlertRule;
use App\Alerting\Enum\TriggerType;
use App\Monitoring\Event\CheckExecuted;
use App\Notification\Message\NotificationMessage;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(index: TriggerType::CHECK_FAILED->value)]
final readonly class CheckFailedEvaluator implements CheckTriggerEvaluator
{
    public function evaluate(AlertRule $rule, object $config, CheckExecuted $event): ?NotificationMessage
    {
        \assert($config instanceof CheckFailedConfig);

        // Exactly at the threshold: one alert per run of failures, not one per failure after it.
        if ($event->success || $event->consecutiveFailures !== $config->failures) {
            return null;
        }

        $check = $rule->getCheck();
        \assert($check !== null);

        return new NotificationMessage(
            \sprintf('%s / %s nie działa', $check->getService()->getName(), $check->getName()),
            \sprintf(
                "Porażek z rzędu: %d. Ostatnia: %s.\nBłąd: %s",
                $event->consecutiveFailures,
                $event->checkedAt->format('Y-m-d H:i:s'),
                $event->error ?? 'brak opisu',
            ),
        );
    }
}
