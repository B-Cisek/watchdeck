<?php

declare(strict_types=1);

namespace App\Alerting\Evaluator;

use App\Alerting\Entity\AlertRule;
use App\Monitoring\Event\CheckExecuted;
use App\Notification\Message\NotificationMessage;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** One per check trigger, tagged with its value: #[AsTaggedItem(TriggerType::X->value)]. */
#[AutoconfigureTag]
interface CheckTriggerEvaluator
{
    /**
     * @param object $config the rule's config, of its trigger's config class
     *
     * @return null|NotificationMessage the alert to send, null when the run does not trigger the rule
     */
    public function evaluate(AlertRule $rule, object $config, CheckExecuted $event): ?NotificationMessage;
}
