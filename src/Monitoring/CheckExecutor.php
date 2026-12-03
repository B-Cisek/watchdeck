<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Monitoring\Entity\Check;
use App\Monitoring\Entity\CheckResult;
use App\Monitoring\Event\CheckExecuted;
use App\Monitoring\Event\CheckStatusChanged;
use App\Monitoring\Runner\CheckRunnerInterface;
use App\Shared\Bus\Async\EventBus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\Attribute\Target;

final readonly class CheckExecutor
{
    public function __construct(
        #[AutowireLocator(CheckRunnerInterface::class)]
        private ContainerInterface $runners,
        private EntityManagerInterface $entityManager,
        private EventBus $eventBus,
        #[Target('checks')]
        private LoggerInterface $logger,
    ) {}

    public function execute(Check $check): CheckResult
    {
        $previous = $check->getStatus();
        $previousFailures = $check->getConsecutiveFailures();

        /** @var CheckRunnerInterface $runner */
        $runner = $this->runners->get($check->getType()->value);
        $outcome = $runner->run($check);

        $checkedAt = new \DateTimeImmutable();
        $check->record($outcome, $checkedAt);
        $result = CheckResult::fromOutcome($check, $outcome, $checkedAt);

        $this->entityManager->persist($result);
        $this->entityManager->flush();

        $this->logger->debug('Check {name} ({check}) ran: {success} in {duration} ms', [
            'check' => $check->getId()->toRfc4122(),
            'name' => $check->getName(),
            'type' => $check->getType()->value,
            'config' => $check->getConfig(),
            'success' => $outcome->success,
            'duration' => $outcome->durationMs,
            'error' => $outcome->error,
            'details' => $outcome->details,
            'status' => $check->getStatus()->value,
            'consecutiveFailures' => $check->getConsecutiveFailures(),
        ]);

        $this->eventBus->dispatch(new CheckExecuted(
            checkId: $check->getId(),
            serviceId: $check->getService()->getId(),
            success: $outcome->success,
            durationMs: $outcome->durationMs,
            checkedAt: $checkedAt,
            consecutiveFailures: $check->getConsecutiveFailures(),
            previousConsecutiveFailures: $previousFailures,
            error: $outcome->error,
        ));

        if ($previous !== $check->getStatus()) {
            $this->eventBus->dispatch(new CheckStatusChanged(
                checkId: $check->getId(),
                serviceId: $check->getService()->getId(),
                checkName: $check->getName(),
                serviceName: $check->getService()->getName(),
                previous: $previous,
                current: $check->getStatus(),
                changedAt: $checkedAt,
            ));
        }

        return $result;
    }
}
