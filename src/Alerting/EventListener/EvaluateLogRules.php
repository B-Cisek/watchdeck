<?php

declare(strict_types=1);

namespace App\Alerting\EventListener;

use App\Alerting\AlertSender;
use App\Alerting\Config\AlertRuleConfigFactory;
use App\Alerting\Config\CountsOccurrences;
use App\Alerting\Entity\AlertRule;
use App\Alerting\Evaluator\LogTriggerEvaluator;
use App\Alerting\Exception\LogMatchFailed;
use App\Alerting\Repository\AlertRuleRepository;
use App\Logs\Entity\LogLine;
use App\Logs\Event\LogLinesIngested;
use App\Logs\Repository\LogLineRepository;
use App\Notification\Message\NotificationMessage;
use App\Shared\Bus\EventHandler;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Counts the matching lines of a batch on every log rule watching its source.
 *
 * - The window runs on the time a line was logged, so a batch that arrives late counts right.
 * - A rule sends at most one alert per batch: a burst of 500 matching lines is one alert.
 * - During its cooldown a rule counts nothing, so after it a new alert needs new occurrences.
 * - The rules are locked for the event.bus transaction: two batches never count over each other.
 */
final readonly class EvaluateLogRules implements EventHandler
{
    private const int EXCERPT_LENGTH = 500;

    public function __construct(
        private AlertRuleRepository $rules,
        private LogLineRepository $lines,
        private AlertRuleConfigFactory $configFactory,
        #[AutowireLocator(LogTriggerEvaluator::class)]
        private ContainerInterface $evaluators,
        private AlertSender $sender,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(LogLinesIngested $event): void
    {
        // Most batches belong to sources without rules: those never load their lines.
        $rules = $this->rules->findEnabledForLogSourceLocked($event->logSourceId, $event->serviceId);
        if ($rules === []) {
            return;
        }

        $now = $this->clock->now();
        $lines = null;

        foreach ($rules as $rule) {
            if ($rule->isCoolingDown($now)) {
                continue;
            }

            try {
                $config = $this->configFactory->create($rule->getTrigger(), $rule->getConfig());
            } catch (SerializerException|ValidationFailedException $e) {
                // Stored validated, so only a hand edit gets here; the other rules still count.
                $this->logger->error('Alert rule {rule} has an invalid config', [
                    'rule' => $rule->getId()->toRfc4122(),
                    'exception' => $e,
                ]);

                continue;
            }
            \assert($config instanceof CountsOccurrences);

            /** @var LogTriggerEvaluator $evaluator */
            $evaluator = $this->evaluators->get($rule->getTrigger()->value);
            $lines ??= $this->lines->findByIdsInLogOrder($event->lineIds);

            $this->evaluate($rule, $config, $evaluator, $lines, $now);
        }
    }

    /** @param list<LogLine> $lines */
    private function evaluate(AlertRule $rule, CountsOccurrences $config, LogTriggerEvaluator $evaluator, array $lines, \DateTimeImmutable $now): void
    {
        $failure = null;

        foreach ($lines as $line) {
            try {
                if (!$evaluator->matches($config, $line->getMessage())) {
                    continue;
                }
            } catch (LogMatchFailed $e) {
                // Counted as no match; logged once per batch, not once per line.
                $failure ??= $e;

                continue;
            }

            if ($rule->hit($line->getLoggedAt(), $config->occurrences, $config->windowSeconds)) {
                $this->sender->send($rule, $this->message($rule, $config, $evaluator, $line), $now);

                break;
            }
        }

        if ($failure !== null) {
            $this->logger->warning('Alert rule {rule} could not match some lines: {error}', [
                'rule' => $rule->getId()->toRfc4122(),
                'error' => $failure->getMessage(),
            ]);
        }
    }

    /** Built before the rule is marked fired, which clears its window. */
    private function message(AlertRule $rule, CountsOccurrences $config, LogTriggerEvaluator $evaluator, LogLine $line): NotificationMessage
    {
        $subject = \sprintf(
            '%s / %s: log %s',
            $rule->getService()->getName(),
            $line->getLogSource()->getContainerName(),
            $evaluator->describe($config),
        );

        if ($config->occurrences === 1) {
            return new NotificationMessage($subject, \sprintf(
                "Linia z %s:\n%s",
                $line->getLoggedAt()->format('Y-m-d H:i:s'),
                $this->excerpt($line->getMessage()),
            ));
        }

        return new NotificationMessage($subject, \sprintf(
            "Wystąpień: %d w oknie %s (od %s).\nOstatnia linia z %s:\n%s",
            $config->occurrences,
            $this->window((int) $config->windowSeconds),
            $rule->getWindowStartedAt()?->format('Y-m-d H:i:s') ?? '?',
            $line->getLoggedAt()->format('Y-m-d H:i:s'),
            $this->excerpt($line->getMessage()),
        ));
    }

    private function excerpt(string $message): string
    {
        return mb_strlen($message) > self::EXCERPT_LENGTH
            ? mb_substr($message, 0, self::EXCERPT_LENGTH).'…'
            : $message;
    }

    private function window(int $seconds): string
    {
        return match (true) {
            $seconds % 3600 === 0 => \sprintf('%d h', $seconds / 3600),
            $seconds % 60 === 0 => \sprintf('%d min', $seconds / 60),
            default => \sprintf('%d s', $seconds),
        };
    }
}
