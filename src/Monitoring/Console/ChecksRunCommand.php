<?php

declare(strict_types=1);

namespace App\Monitoring\Console;

use App\Monitoring\Message\RunCheck;
use App\Monitoring\Repository\CheckRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

#[AsCommand('app:checks:run', 'Queue every due check to be run by a worker')]
#[AsPeriodicTask(frequency: '10 seconds')]
final readonly class ChecksRunCommand
{
    public function __construct(
        private LockFactory $lockFactory,
        private LoggerInterface $logger,
        private CheckRepository $checks,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
    ) {}

    public function __invoke(): int
    {
        $lock = $this->lockFactory->createLock('checks-run');

        if (!$lock->acquire()) {
            return Command::SUCCESS;
        }

        try {
            $now = new \DateTimeImmutable();
            $due = $this->checks->findDue($now);

            // Claimed before they are queued: the next tick must not queue a check again while
            // its message still waits. A message that gets lost costs one interval, not more.
            foreach ($due as $check) {
                $check->claim($now);
            }
            $this->entityManager->flush();

            foreach ($due as $check) {
                try {
                    $this->bus->dispatch(new RunCheck($check->getId(), $now));
                } catch (\Throwable $e) {
                    $this->logger->error('Check could not be queued', [
                        'check' => $check->getId()->toRfc4122(),
                        'exception' => $e,
                    ]);
                }
            }
        } finally {
            $lock->release();
        }

        return Command::SUCCESS;
    }
}
