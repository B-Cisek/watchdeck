<?php

declare(strict_types=1);

namespace App\Tests\Monitoring\Console;

use App\Monitoring\Event\CheckExecuted;
use App\Monitoring\Event\CheckStatusChanged;
use App\Tests\Monitoring\DatabaseTestCase;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\RoutableMessageBus;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * app:checks:run as the scheduler worker runs it: a RunCommandMessage without a bus name,
 * which the worker hands to the default bus.
 *
 * @internal
 *
 * @coversNothing
 */
final class ScheduledChecksRunTest extends DatabaseTestCase
{
    public function test_events_of_a_check_are_sent_before_the_next_check_runs(): void
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $sentWhenRequested = [];
        $this->mockHttp(new MockHttpClient(static function () use ($transport, &$sentWhenRequested): MockResponse {
            $sentWhenRequested[] = \count($transport->getSent());

            return new MockResponse('ok');
        }));
        $this->persistCheck(['url' => 'https://a.shop.com'], name: 'a');
        $this->persistCheck(['url' => 'https://b.shop.com'], name: 'b');

        $this->runAsScheduler();

        // A first success sends CheckExecuted and CheckStatusChanged (pending -> up). The second
        // check already sees both of the first one's: events do not wait for the whole run.
        self::assertSame([0, 2], $sentWhenRequested);
        self::assertSame(
            [CheckExecuted::class, CheckStatusChanged::class, CheckExecuted::class, CheckStatusChanged::class],
            array_map(static fn (Envelope $envelope): string => $envelope->getMessage()::class, $transport->getSent()),
        );
    }

    public function test_scheduler_messages_are_not_handled_in_one_database_transaction(): void
    {
        $this->persistCheck(['url' => 'https://a.shop.com']);
        $connection = $this->entityManager->getConnection();
        // The test itself runs in a transaction; a bus that opens its own would nest one more.
        $levelOutside = $connection->getTransactionNestingLevel();
        $levelsDuringRun = [];
        $this->mockHttp(new MockHttpClient(static function () use ($connection, &$levelsDuringRun): MockResponse {
            $levelsDuringRun[] = $connection->getTransactionNestingLevel();

            return new MockResponse('ok');
        }));

        $this->runAsScheduler();

        self::assertSame([$levelOutside], $levelsDuringRun);
    }

    private function runAsScheduler(): void
    {
        $bus = self::getContainer()->get('messenger.routable_message_bus');
        self::assertInstanceOf(RoutableMessageBus::class, $bus);
        $bus->dispatch(new Envelope(new RunCommandMessage('app:checks:run')));
    }
}
