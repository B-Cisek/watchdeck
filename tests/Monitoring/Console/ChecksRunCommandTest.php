<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\Console;

use App\Monitoring\Entity\Check;
use App\Monitoring\Entity\CheckResult;
use App\Monitoring\Enum\CheckStatus;
use App\Monitoring\Message\RunCheck;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Envelope;

/**
 * @internal
 *
 * @coversNothing
 */
final class ChecksRunCommandTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->mockHttp(new MockHttpClient(static fn () => new MockResponse('ok')));
    }

    public function test_due_check_is_queued_not_run(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);

        $this->runDueChecks();

        self::assertSame([$check->getId()->toRfc4122()], $this->queuedCheckIds());
        self::assertSame(0, $this->resultCount());
        self::assertSame(CheckStatus::PENDING, $this->reload($check)->getStatus());
    }

    public function test_queued_check_is_not_queued_again_until_its_interval_passes(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);

        $before = new \DateTimeImmutable('@'.time()); // whole seconds, as the column stores them
        $this->runDueChecks();
        $this->runDueChecks();

        self::assertCount(1, $this->queuedCheckIds());
        self::assertGreaterThanOrEqual($before->modify('+60 seconds'), $this->reload($check)->getNextCheckAt());
    }

    public function test_due_checks_are_queued_oldest_first(): void
    {
        $later = $this->persistCheck(['url' => 'https://a.shop.com'], name: 'later');
        $earlier = $this->persistCheck(['url' => 'https://b.shop.com'], name: 'earlier');
        $this->update($earlier, 'nextCheckAt', new \DateTimeImmutable('-1 hour'));

        $this->runDueChecks();

        self::assertSame([$earlier->getId()->toRfc4122(), $later->getId()->toRfc4122()], $this->queuedCheckIds());
    }

    public function test_disabled_check_is_skipped(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);
        $this->update($check, 'enabled', false);

        $this->runDueChecks();

        self::assertSame([], $this->queuedCheckIds());
    }

    public function test_check_scheduled_in_the_future_is_skipped(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);
        $this->update($check, 'nextCheckAt', new \DateTimeImmutable('+1 hour'));

        $this->runDueChecks();

        self::assertSame([], $this->queuedCheckIds());
    }

    public function test_nothing_is_queued_while_another_run_holds_the_lock(): void
    {
        $this->persistCheck(['url' => 'https://shop.com/health']);
        $lock = self::getContainer()->get(LockFactory::class)->createLock('checks-run');
        self::assertTrue($lock->acquire());

        try {
            $this->runDueChecks();
        } finally {
            $lock->release();
        }

        self::assertSame([], $this->queuedCheckIds());
    }

    public function test_queued_check_is_run_by_a_checks_worker(): void
    {
        $check = $this->persistCheck(['url' => 'https://shop.com/health']);

        $this->runDueChecks();
        $this->consume('checks');

        self::assertSame(CheckStatus::UP, $this->reload($check)->getStatus());
        self::assertSame(1, $this->resultCount());
    }

    private function runDueChecks(): void
    {
        $command = new Application(self::$kernel)->find('app:checks:run');
        $tester = new CommandTester($command);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
    }

    /** @return list<string> */
    private function queuedCheckIds(): array
    {
        return array_map(static function (Envelope $envelope): string {
            $message = $envelope->getMessage();
            self::assertInstanceOf(RunCheck::class, $message);

            return $message->checkId->toRfc4122();
        }, $this->transport('checks')->getSent());
    }

    private function update(Check $check, string $field, mixed $value): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(Check::class, 'c')
            ->set('c.'.$field, ':value')
            ->where('c.id = :id')
            ->setParameter('value', $value, $this->entityManager->getClassMetadata(Check::class)->getTypeOfField($field))
            ->setParameter('id', $check->getId(), 'uuid')
            ->getQuery()
            ->execute()
        ;

        $this->entityManager->clear();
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
