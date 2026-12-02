<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\MessageHandler;

use App\Monitoring\Entity\Check;
use App\Monitoring\Entity\CheckResult;
use App\Monitoring\Enum\CheckStatus;
use App\Monitoring\Event\CheckExecuted;
use App\Monitoring\Event\CheckStatusChanged;
use App\Monitoring\Message\RunCheck;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Uid\Uuid;

/**
 * RunCheck as a worker on the "checks" transport receives it.
 *
 * @internal
 *
 * @coversNothing
 */
final class RunCheckHandlerTest extends DatabaseTestCase
{
    public function test_check_is_run_and_its_events_are_queued(): void
    {
        $this->mockHttp(new MockHttpClient(new MockResponse('ok')));
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);

        $this->receive($check->getId());

        self::assertSame(CheckStatus::UP, $this->reload($check)->getStatus());
        self::assertSame(1, $this->resultCount());
        self::assertSame(
            [CheckExecuted::class, CheckStatusChanged::class],
            array_map(static fn (Envelope $envelope): string => $envelope->getMessage()::class, $this->transport('async')->getSent()),
        );
    }

    public function test_check_deleted_while_queued_is_ignored(): void
    {
        $this->receive(Uuid::v7());

        self::assertSame(0, $this->resultCount());
    }

    public function test_check_paused_while_queued_is_skipped(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);
        $check->setEnabled(false);
        $this->entityManager->flush();

        $this->receive($check->getId());

        self::assertSame(0, $this->resultCount());
    }

    public function test_message_older_than_one_interval_is_dropped(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']); // 60 s interval

        $this->receive($check->getId(), new \DateTimeImmutable('-61 seconds'));

        self::assertSame(0, $this->resultCount());
    }

    public function test_check_already_running_elsewhere_is_skipped(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);
        $lock = self::getContainer()->get(LockFactory::class)->createLock('check-'.$check->getId()->toRfc4122());
        self::assertTrue($lock->acquire());

        try {
            $this->receive($check->getId());
        } finally {
            $lock->release();
        }

        self::assertSame(0, $this->resultCount());
    }

    public function test_broken_config_is_logged_not_thrown_and_is_not_a_failure(): void
    {
        $check = $this->persistCheck([]);

        $this->receive($check->getId());

        $reloaded = $this->reload($check);
        self::assertSame(CheckStatus::PENDING, $reloaded->getStatus());
        self::assertNull($reloaded->getLastCheckedAt());
        self::assertSame(0, $this->resultCount());
    }

    public function test_check_is_not_run_inside_a_database_transaction(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);
        $connection = $this->entityManager->getConnection();
        // The test itself runs in a transaction; a bus that opens its own would nest one more.
        $levelOutside = $connection->getTransactionNestingLevel();
        $levelsDuringRun = [];
        $this->mockHttp(new MockHttpClient(static function () use ($connection, &$levelsDuringRun): MockResponse {
            $levelsDuringRun[] = $connection->getTransactionNestingLevel();

            return new MockResponse('ok');
        }));

        $this->receive($check->getId());

        self::assertSame([$levelOutside], $levelsDuringRun);
    }

    private function receive(Uuid $checkId, \DateTimeImmutable $scheduledAt = new \DateTimeImmutable()): void
    {
        $this->handleReceived(new RunCheck($checkId, $scheduledAt), 'checks');
    }

    private function reload(Check $check): Check
    {
        $this->entityManager->clear();

        return $this->entityManager->find(Check::class, $check->getId());
    }

    private function resultCount(): int
    {
        return $this->entityManager->getRepository(CheckResult::class)->count();
    }
}
