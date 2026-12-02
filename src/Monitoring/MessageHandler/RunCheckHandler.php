<?php

declare(strict_types=1);

namespace App\Monitoring\MessageHandler;

use App\Monitoring\CheckExecutor;
use App\Monitoring\Message\RunCheck;
use App\Monitoring\Repository\CheckRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * On default.bus, which has no doctrine_transaction: no transaction is held open while the check
 * waits on the network.
 */
#[AsMessageHandler(bus: 'default.bus')]
final readonly class RunCheckHandler
{
    public function __construct(
        private CheckRepository $checks,
        private CheckExecutor $executor,
        private LockFactory $lockFactory,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(RunCheck $message): void
    {
        $check = $this->checks->find($message->checkId);

        if ($check === null || !$check->isEnabled()) {
            return;
        }

        // Waited longer than one interval: the scheduler has queued a newer run already.
        $staleBefore = new \DateTimeImmutable()->modify(\sprintf('-%d seconds', $check->getIntervalSeconds()));
        if ($message->scheduledAt < $staleBefore) {
            return;
        }

        // Two runs of one check at once would race on its status and failure counter.
        $lock = $this->lockFactory->createLock('check-'.$check->getId()->toRfc4122());
        if (!$lock->acquire()) {
            return;
        }

        try {
            $this->executor->execute($check);
        } catch (\Throwable $e) {
            $this->logger->error('Check could not be executed', [
                'check' => $check->getId()->toRfc4122(),
                'exception' => $e,
            ]);
        } finally {
            $lock->release();
        }
    }
}
