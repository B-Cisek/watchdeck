<?php

declare(strict_types=1);

namespace App\Alerting\EventListener;

use App\Alerting\AlertSender;
use App\Alerting\Config\AlertRuleConfigFactory;
use App\Alerting\Evaluator\CheckTriggerEvaluator;
use App\Alerting\Repository\AlertRuleRepository;
use App\Monitoring\Event\CheckExecuted;
use App\Shared\Bus\EventHandler;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Checks every rule of the check against its run. No lock: a rule only reads the event and its
 * cooldown, and the event worker handles one message at a time.
 */
final readonly class EvaluateCheckRules implements EventHandler
{
    public function __construct(
        private AlertRuleRepository $rules,
        private AlertRuleConfigFactory $configFactory,
        #[AutowireLocator(CheckTriggerEvaluator::class)]
        private ContainerInterface $evaluators,
        private AlertSender $sender,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(CheckExecuted $event): void
    {
        $now = $this->clock->now();

        foreach ($this->rules->findEnabledForCheck($event->checkId) as $rule) {
            if ($rule->isCoolingDown($now)) {
                continue;
            }

            try {
                $config = $this->configFactory->create($rule->getTrigger(), $rule->getConfig());
            } catch (SerializerException|ValidationFailedException $e) {
                // Stored validated, so only a hand edit gets here. A retry would fail the same way,
                // and the other rules of the check must still be evaluated.
                $this->logger->error('Alert rule {rule} has an invalid config', [
                    'rule' => $rule->getId()->toRfc4122(),
                    'exception' => $e,
                ]);

                continue;
            }

            /** @var CheckTriggerEvaluator $evaluator */
            $evaluator = $this->evaluators->get($rule->getTrigger()->value);
            $message = $evaluator->evaluate($rule, $config, $event);

            if ($message !== null) {
                $this->sender->send($rule, $message, $now);
            }
        }
    }
}
